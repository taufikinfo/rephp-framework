<?php

declare(strict_types=1);

/**
 * Load test configuration
 */
return [
    // Connection test settings - Windows 11 optimized
    'connection_tests' => [
        'target_connections' => PHP_OS_FAMILY === 'Windows' ? 800 : 1000,
        'connection_batch_size' => PHP_OS_FAMILY === 'Windows' ? 25 : 50,
        'batch_delay' => PHP_OS_FAMILY === 'Windows' ? 0.2 : 0.1, // seconds
        'connection_timeout' => PHP_OS_FAMILY === 'Windows' ? 180 : 120, // seconds
        'success_rate_threshold' => PHP_OS_FAMILY === 'Windows' ? 0.90 : 0.95, // 90% for Windows
        'max_connection_time' => PHP_OS_FAMILY === 'Windows' ? 90 : 60, // seconds
    ],

    // Pool scaling test settings
    'pool_scaling' => [
        'initial_connections' => 500,
        'expected_min_pools' => 2,
        'utilization_threshold' => 0.7,
        'max_error_rate' => 0.05, // 5%
    ],

    // Resource monitoring settings
    'resource_monitoring' => [
        'load_connections' => 800,
        'message_load_rate' => 100, // messages per second
        'monitoring_duration' => 60, // seconds
        'cpu_alert_threshold' => 80, // percentage
        'memory_alert_threshold' => 85, // percentage
    ],

    // Load balancer test settings
    'load_balancer' => [
        'simulated_requests' => 1000,
        'max_error_rate' => 0.1, // 10%
        'max_response_time' => 500, // milliseconds
        'server_instances' => 3,
    ],

    // Message throughput settings
    'message_throughput' => [
        'connections' => 500,
        'messages_per_connection' => 10,
        'min_throughput' => 1000, // messages per second
        'min_delivery_rate' => 0.95, // 95%
        'test_timeout' => 120, // seconds
    ],

    // Connection stability settings
    'connection_stability' => [
        'connections' => 300,
        'test_duration' => 60, // seconds
        'heartbeat_interval' => 5, // seconds
        'min_stability_rate' => 0.9, // 90%
        'max_drop_rate' => 0.1, // 10%
    ],

    // Performance benchmark settings
    'performance_benchmark' => [
        'connection_counts' => [100, 250, 500, 750, 1000],
        'timeout_per_test' => 60, // seconds
        'memory_limit_mb' => 512,
        'expected_min_rate' => 50, // connections per second
    ],

    // Server configuration for load testing - Windows 11 optimized
    'server_config' => [
        'max_connections_per_pool' => PHP_OS_FAMILY === 'Windows' ? 200 : 250,
        'max_pools' => PHP_OS_FAMILY === 'Windows' ? 6 : 8,
        'enable_auto_scaling' => true,
        'stats_interval' => 5,
        'scaling_check_interval' => 10,
        'cpu_scale_up_threshold' => PHP_OS_FAMILY === 'Windows' ? 75 : 70,
        'memory_scale_up_threshold' => PHP_OS_FAMILY === 'Windows' ? 85 : 80,
        'connection_scale_up_threshold' => 0.8,
        'scale_down_threshold' => 0.3,
        'min_server_instances' => 1,
        'max_server_instances' => PHP_OS_FAMILY === 'Windows' ? 3 : 4,
    ],

    // Test environment settings
    'environment' => [
        'test_host' => '127.0.0.1',
        'test_port' => 8081,
        'enable_debug_output' => true,
        'log_level' => 'info',
        'cleanup_after_test' => true,
    ],

    // Performance thresholds - Windows 11 adjusted
    'performance_thresholds' => [
        'max_connection_establishment_time' => PHP_OS_FAMILY === 'Windows' ? 90 : 60, // seconds
        'min_connections_per_second' => PHP_OS_FAMILY === 'Windows' ? 30 : 50,
        'max_memory_usage_mb' => PHP_OS_FAMILY === 'Windows' ? 768 : 512,
        'max_cpu_usage_percent' => PHP_OS_FAMILY === 'Windows' ? 95 : 90,
        'min_message_throughput' => PHP_OS_FAMILY === 'Windows' ? 800 : 1000, // messages/second
        'max_response_time_ms' => PHP_OS_FAMILY === 'Windows' ? 150 : 100,
        'min_uptime_percent' => PHP_OS_FAMILY === 'Windows' ? 95.0 : 99.0,
    ],

    // Monitoring and alerting
    'monitoring' => [
        'collect_metrics' => true,
        'metric_collection_interval' => 1, // seconds
        'enable_alerts' => true,
        'alert_cooldown' => 30, // seconds
        'export_results' => true,
        'results_format' => 'json', // json, csv, xml
    ],
];