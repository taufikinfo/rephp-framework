<?php

/**
 * Comprehensive test configuration
 * Defines test settings, thresholds, and environment configuration
 * 
 * Requirements: 10.1, 10.3 - Performance and compatibility requirements
 */

return [
    // Performance thresholds (in milliseconds)
    'performance' => [
        'component_creation' => 50,
        'state_update' => 25,
        'event_handling' => 30,
        'template_rendering' => 40,
        'websocket_message' => 20,
        'state_synchronization' => 50,
        'concurrent_operations' => 100,
        'overall_response_time' => 100
    ],

    // Memory usage limits
    'memory' => [
        'max_total_usage' => 50 * 1024 * 1024, // 50MB
        'max_per_component' => 500 * 1024,     // 500KB
        'max_memory_leak' => 1024 * 1024       // 1MB
    ],

    // Browser compatibility requirements
    'browsers' => [
        'supported' => [
            'chrome' => '90+',
            'firefox' => '88+',
            'safari' => '14+',
            'edge' => '90+'
        ],
        'features' => [
            'websocket' => true,
            'fetch' => true,
            'promise' => true,
            'es6' => true,
            'css_flexbox' => true,
            'css_grid' => true,
            'local_storage' => true,
            'session_storage' => true
        ]
    ],

    // Load testing configuration
    'load_testing' => [
        'concurrent_connections' => 1000,
        'test_duration' => 300, // 5 minutes
        'ramp_up_time' => 60,   // 1 minute
        'acceptable_error_rate' => 0.01, // 1%
        'max_response_time' => 100 // milliseconds
    ],

    // Test environment settings
    'environment' => [
        'php_version' => '8.1+',
        'extensions' => [
            'mbstring',
            'xml',
            'ctype',
            'iconv',
            'intl',
            'pdo',
            'dom',
            'filter',
            'json',
            'pcre',
            'session',
            'tokenizer'
        ],
        'memory_limit' => '512M',
        'max_execution_time' => 300
    ],

    // Test data configuration
    'test_data' => [
        'component_iterations' => 100,
        'state_update_iterations' => 100,
        'event_handling_iterations' => 100,
        'template_rendering_iterations' => 100,
        'websocket_message_iterations' => 100,
        'concurrent_operations_count' => 50,
        'large_dataset_size' => 1000
    ],

    // Security test configuration
    'security' => [
        'xss_test_vectors' => [
            '<script>alert("xss")</script>',
            '"><script>alert("xss")</script>',
            'javascript:alert("xss")',
            '<img src="x" onerror="alert(\'xss\')">',
            '<svg onload="alert(\'xss\')">',
            '${alert("xss")}',
            '{{alert("xss")}}'
        ],
        'sql_injection_vectors' => [
            "'; DROP TABLE users; --",
            "' OR '1'='1",
            "' UNION SELECT * FROM users --",
            "'; INSERT INTO users VALUES ('hacker', 'password'); --"
        ],
        'csrf_token_length' => 32,
        'session_timeout' => 3600 // 1 hour
    ],

    // Reporting configuration
    'reporting' => [
        'output_formats' => ['json', 'html', 'junit'],
        'include_coverage' => true,
        'include_performance_metrics' => true,
        'include_memory_usage' => true,
        'detailed_errors' => true,
        'screenshot_on_failure' => true
    ],

    // CI/CD integration settings
    'ci' => [
        'fail_on_coverage_below' => 80, // 80% coverage required
        'fail_on_performance_regression' => true,
        'parallel_execution' => true,
        'retry_failed_tests' => 2,
        'timeout_per_test' => 30 // seconds
    ],

    // Database configuration for tests
    'database' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => 'test_'
    ],

    // WebSocket test server configuration
    'websocket' => [
        'host' => 'localhost',
        'port' => 8080,
        'timeout' => 5,
        'max_connections' => 1000
    ],

    // Mock services configuration
    'mocks' => [
        'enable_http_mocks' => true,
        'enable_database_mocks' => true,
        'enable_websocket_mocks' => true,
        'mock_external_apis' => true
    ],

    // Test suite configuration
    'suites' => [
        'unit' => [
            'enabled' => true,
            'path' => 'tests/Core',
            'timeout' => 300,
            'parallel' => true,
            'coverage' => true
        ],
        'integration' => [
            'enabled' => true,
            'path' => 'tests/Integration',
            'timeout' => 600,
            'parallel' => false,
            'coverage' => true
        ],
        'performance' => [
            'enabled' => true,
            'path' => 'tests/Performance',
            'timeout' => 900,
            'parallel' => false,
            'coverage' => false
        ],
        'load' => [
            'enabled' => false, // Only enabled on demand
            'path' => 'tests/Load',
            'timeout' => 1800,
            'parallel' => false,
            'coverage' => false
        ],
        'javascript' => [
            'enabled' => true,
            'path' => 'tests/js',
            'timeout' => 300,
            'parallel' => true,
            'coverage' => true
        ],
        'browser' => [
            'enabled' => true,
            'path' => 'tests/Integration/BrowserCompatibilityTest.php',
            'timeout' => 600,
            'parallel' => false,
            'coverage' => false
        ]
    ]
];