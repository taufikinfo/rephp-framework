<?php

declare(strict_types=1);

namespace Rephp\Core;

use Rephp\Services\SecurityService;
use Rephp\Core\Exception\SecurityException;

/**
 * Input validation and sanitization for component properties and event data
 */
class InputValidator
{
    private SecurityService $securityService;
    private array $validationRules = [];

    public function __construct(?SecurityService $securityService = null)
    {
        $this->securityService = $securityService ?? new SecurityService();
    }

    /**
     * Add validation rules for a component property
     */
    public function addPropertyRules(string $componentClass, string $property, array $rules): void
    {
        if (!isset($this->validationRules[$componentClass])) {
            $this->validationRules[$componentClass] = [];
        }
        
        $this->validationRules[$componentClass][$property] = $rules;
    }

    /**
     * Validate and sanitize component properties
     */
    public function validateComponentProperties(string $componentClass, array $properties): array
    {
        $sanitized = [];
        $rules = $this->validationRules[$componentClass] ?? [];
        
        // First, check for required properties that are missing
        foreach ($rules as $propertyName => $propertyRules) {
            if (isset($propertyRules['required']) && $propertyRules['required']) {
                if (!array_key_exists($propertyName, $properties) || 
                    $properties[$propertyName] === null || 
                    $properties[$propertyName] === '') {
                    throw new SecurityException("Required property '{$propertyName}' is missing for component '{$componentClass}'");
                }
            }
        }
        
        foreach ($properties as $property => $value) {
            // Sanitize the property name
            $sanitizedProperty = $this->securityService->sanitizeString($property);
            
            // Get validation rules for this property
            $propertyRules = $rules[$property] ?? [];
            
            // Validate the property
            if (!$this->securityService->validateComponentProperty($property, $value, $propertyRules)) {
                throw new SecurityException("Invalid property '{$property}' for component '{$componentClass}'");
            }
            
            // Additional validation based on property rules (before sanitization)
            $this->validatePropertyValue($property, $value, $propertyRules);
            
            // Sanitize the value
            $sanitizedValue = $this->securityService->sanitizeInput($value);
            
            $sanitized[$sanitizedProperty] = $sanitizedValue;
        }
        
        return $sanitized;
    }

    /**
     * Validate and sanitize event data
     */
    public function validateEventData(array $eventData): array
    {
        // Check for SQL injection patterns in all string values
        $this->checkForSqlInjection($eventData);
        
        // Sanitize the entire data structure
        $sanitized = $this->securityService->sanitizeInput($eventData);
        
        // Validate structure
        $this->securityService->validateArrayStructure($sanitized);
        
        return $sanitized;
    }

    /**
     * Validate file upload data
     */
    public function validateFileUpload(array $fileData, array $allowedTypes = [], int $maxSize = 5242880): void
    {
        $errors = $this->securityService->validateFileUpload($fileData, $allowedTypes, $maxSize);
        
        if (!empty($errors)) {
            throw new SecurityException('File upload validation failed: ' . implode(', ', $errors));
        }
    }

    /**
     * Validate user input for specific data types
     */
    public function validateUserInput(mixed $input, string $type, array $options = []): mixed
    {
        // First sanitize the input
        $sanitized = $this->securityService->sanitizeInput($input);
        
        // Then validate based on type
        switch ($type) {
            case 'email':
                if (!$this->securityService->validateEmail((string) $sanitized)) {
                    throw new SecurityException('Invalid email format');
                }
                break;
                
            case 'url':
                if (!$this->securityService->validateUrl((string) $sanitized)) {
                    throw new SecurityException('Invalid URL format');
                }
                break;
                
            case 'integer':
                $min = $options['min'] ?? null;
                $max = $options['max'] ?? null;
                if (!$this->securityService->validateInteger($sanitized, $min, $max)) {
                    throw new SecurityException('Invalid integer value');
                }
                $sanitized = (int) $sanitized;
                break;
                
            case 'string':
                $minLength = $options['min_length'] ?? 0;
                $maxLength = $options['max_length'] ?? null;
                if (!$this->securityService->validateStringLength((string) $sanitized, $minLength, $maxLength)) {
                    throw new SecurityException('Invalid string length');
                }
                break;
                
            case 'html':
                $allowedTags = $options['allowed_tags'] ?? null;
                $sanitized = $this->securityService->sanitizeHtml((string) $input, $allowedTags);
                break;
                
            case 'password':
                $minLength = $options['min_length'] ?? 8;
                if (!$this->securityService->validateStringLength((string) $sanitized, $minLength)) {
                    throw new SecurityException('Password too short');
                }
                // Don't sanitize passwords (they might contain special chars)
                $sanitized = $input;
                break;
        }
        
        return $sanitized;
    }

    /**
     * Validate property value against specific rules
     */
    private function validatePropertyValue(string $property, mixed $value, array $rules): void
    {
        foreach ($rules as $rule => $params) {
            switch ($rule) {
                case 'sql_safe':
                    if ($params && is_string($value) && !$this->securityService->validateSqlInjection($value)) {
                        throw new SecurityException("Property '{$property}' contains potential SQL injection");
                    }
                    break;
                    
                case 'no_html':
                    if ($params && is_string($value) && $value !== strip_tags($value)) {
                        throw new SecurityException("Property '{$property}' contains HTML tags");
                    }
                    break;
                    
                case 'alphanumeric':
                    if ($params && is_string($value) && !preg_match('/^[a-zA-Z0-9]+$/', $value)) {
                        throw new SecurityException("Property '{$property}' must be alphanumeric");
                    }
                    break;
                    
                case 'no_special_chars':
                    if ($params && is_string($value) && !preg_match('/^[a-zA-Z0-9\s]+$/', $value)) {
                        throw new SecurityException("Property '{$property}' contains special characters");
                    }
                    break;
            }
        }
    }

    /**
     * Check for SQL injection patterns in data
     */
    private function checkForSqlInjection(array $data): void
    {
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                if (!$this->securityService->validateSqlInjection($value)) {
                    throw new SecurityException("Potential SQL injection detected in field '{$key}'");
                }
            } elseif (is_array($value)) {
                $this->checkForSqlInjection($value);
            }
        }
    }

    /**
     * Get validation rules for a component
     */
    public function getComponentRules(string $componentClass): array
    {
        return $this->validationRules[$componentClass] ?? [];
    }

    /**
     * Remove validation rules for a component
     */
    public function removeComponentRules(string $componentClass): void
    {
        unset($this->validationRules[$componentClass]);
    }

    /**
     * Validate component state data
     */
    public function validateComponentState(string $componentClass, array $state): array
    {
        return $this->validateComponentProperties($componentClass, $state);
    }

    /**
     * Sanitize output data for rendering
     */
    public function sanitizeOutput(mixed $data): mixed
    {
        if (is_string($data)) {
            // For output, we want to preserve some HTML but ensure it's safe
            return $this->securityService->sanitizeHtml($data);
        }
        
        if (is_array($data)) {
            $sanitized = [];
            foreach ($data as $key => $value) {
                $sanitized[$key] = $this->sanitizeOutput($value);
            }
            return $sanitized;
        }
        
        return $data;
    }

    /**
     * Get security service instance
     */
    public function getSecurityService(): SecurityService
    {
        return $this->securityService;
    }
}