# Comprehensive Test Suite

This directory contains the comprehensive test suite for the Reactive PHP Framework (RePHP). The test suite is designed to validate all aspects of the framework including functionality, performance, browser compatibility, and security.

## Test Structure

```
tests/
├── Core/                    # Unit tests for core components
├── Integration/             # Integration tests for complete workflows
├── Performance/             # Performance benchmarks and load tests
├── Load/                    # High-load concurrent connection tests
├── Services/                # Service layer tests
├── js/                      # JavaScript client-side tests
├── Pipeline/                # Test pipeline orchestration
├── config/                  # Test configuration files
└── reports/                 # Generated test reports
```

## Requirements Coverage

The test suite validates the following requirements:

### Requirement 10.1 - Performance Requirements
- ✅ Sub-100ms response times for all operations
- ✅ Memory usage optimization
- ✅ Concurrent connection handling (1000+ connections)
- ✅ State synchronization performance

### Requirement 10.3 - Browser Compatibility
- ✅ Modern browser support (Chrome, Firefox, Safari, Edge)
- ✅ WebSocket and AJAX fallback compatibility
- ✅ JavaScript feature detection and polyfills
- ✅ CSS feature compatibility

## Test Suites

### 1. Unit Tests (`tests/Core/`, `tests/Services/`)

Tests individual components in isolation:

- **Component System**: Component creation, state management, lifecycle
- **State Management**: State persistence, synchronization, change detection
- **Event Handling**: Event routing, validation, method invocation
- **Template Engine**: Template rendering, data binding
- **WebSocket Server**: Connection management, message handling
- **Security Services**: Input sanitization, CSRF protection, authentication

**Run unit tests:**
```bash
vendor/bin/phpunit tests/Core tests/Services --testdox
```

### 2. Integration Tests (`tests/Integration/`)

Tests complete user workflows and component interactions:

- **Complete User Workflows**: End-to-end user interactions
- **Multi-Component Interactions**: Component communication and state sharing
- **Routing and Navigation**: URL routing, parameter handling, navigation
- **Security Workflows**: Input validation, CSRF protection, secure operations
- **Session Management**: Session creation, persistence, cleanup
- **Browser Compatibility**: Cross-browser feature support

**Run integration tests:**
```bash
vendor/bin/phpunit tests/Integration --testdox
```

### 3. Performance Tests (`tests/Performance/`)

Benchmarks and performance validation:

- **Response Time Benchmarks**: All operations under 100ms
- **Memory Usage Tests**: Memory efficiency and leak detection
- **Concurrent Operations**: Multi-user scenario performance
- **State Synchronization**: Real-time update performance
- **WebSocket Message Processing**: Message handling efficiency

**Run performance tests:**
```bash
vendor/bin/phpunit tests/Performance --testdox
```

### 4. Load Tests (`tests/Load/`)

High-load and stress testing:

- **Concurrent Connections**: 1000+ simultaneous connections
- **Sustained Load**: Extended duration testing
- **Memory and CPU Usage**: Resource utilization under load
- **Connection Stability**: Connection reliability and recovery

**Run load tests:**
```bash
vendor/bin/phpunit tests/Load --testdox
```

### 5. JavaScript Tests (`tests/js/`)

Client-side functionality testing:

- **WebSocket Client**: Connection management, message handling
- **DOM Updates**: Efficient DOM manipulation and morphing
- **Event Handling**: DOM event capture and transmission
- **Connection Management**: Reconnection and fallback logic
- **Browser Compatibility**: Feature detection and polyfills

**Run JavaScript tests:**
```bash
npm test
```

## Test Pipeline

The automated test pipeline orchestrates all test suites and generates comprehensive reports.

### Local Execution

**Quick tests (unit + integration + JavaScript):**
```bash
php bin/run-test-pipeline.php --quick
```

**Full pipeline (all suites):**
```bash
php bin/run-test-pipeline.php --full
```

**Specific test suite:**
```bash
php bin/run-test-pipeline.php --suite=performance
```

**Generate reports only:**
```bash
php bin/run-test-pipeline.php --report-only
```

### CI/CD Pipeline

The GitHub Actions workflow (`.github/workflows/test-pipeline.yml`) automatically runs:

1. **Unit Tests** - On every push/PR
2. **Integration Tests** - After unit tests pass
3. **JavaScript Tests** - In parallel with PHP tests
4. **Browser Compatibility** - Cross-browser validation
5. **Performance Tests** - Performance regression detection
6. **Load Tests** - On schedule or manual trigger
7. **Security Scan** - Dependency and static analysis
8. **Report Generation** - Comprehensive test reports

## Performance Thresholds

The test suite enforces the following performance requirements:

| Operation | Threshold | Requirement |
|-----------|-----------|-------------|
| Component Creation | < 50ms | 1.1, 1.5 |
| State Update | < 25ms | 2.4, 6.2 |
| Event Handling | < 30ms | 3.4, 3.5 |
| Template Rendering | < 40ms | 1.2, 2.1 |
| WebSocket Message | < 20ms | 4.1, 4.3 |
| State Synchronization | < 50ms | 2.4, 4.3 |
| Overall Response | < 100ms | 10.1 |

## Browser Compatibility Matrix

| Browser | Version | WebSocket | Fetch | ES6 | CSS Grid | CSS Flexbox |
|---------|---------|-----------|-------|-----|----------|-------------|
| Chrome | 90+ | ✅ | ✅ | ✅ | ✅ | ✅ |
| Firefox | 88+ | ✅ | ✅ | ✅ | ✅ | ✅ |
| Safari | 14+ | ✅ | ✅ | ✅ | ✅ | ✅ |
| Edge | 90+ | ✅ | ✅ | ✅ | ✅ | ✅ |

## Test Configuration

Test configuration is managed in `tests/config/test-config.php`:

- Performance thresholds
- Memory limits
- Browser requirements
- Load testing parameters
- Security test vectors
- Environment settings

## Test Reports

The test pipeline generates multiple report formats:

### JSON Report (`tests/reports/pipeline-results.json`)
Machine-readable test results for CI/CD integration.

### HTML Report (`tests/reports/pipeline-results.html`)
Human-readable comprehensive test report with:
- Test suite summaries
- Performance metrics
- Failure details
- Execution times

### JUnit XML (`tests/reports/junit-results.xml`)
Standard JUnit format for CI/CD tool integration.

### Coverage Reports
- PHP: Generated by PHPUnit with Xdebug
- JavaScript: Generated by Jest

## Troubleshooting

### Common Issues

**1. Performance test failures:**
- Check system resources (CPU, memory)
- Ensure no other processes are consuming resources
- Verify test environment matches requirements

**2. Browser compatibility test failures:**
- Install required browser drivers
- Check browser versions
- Verify WebSocket server is running

**3. Load test timeouts:**
- Increase PHP memory limit
- Adjust test timeouts in configuration
- Check network connectivity

**4. JavaScript test failures:**
- Ensure Node.js and npm are installed
- Run `npm install` to install dependencies
- Check Jest configuration

### Debug Mode

Enable debug mode for detailed test output:

```bash
# PHP tests with debug
vendor/bin/phpunit --debug --verbose

# JavaScript tests with debug
npm test -- --verbose --detectOpenHandles
```

### Test Data Cleanup

Clean up test artifacts:

```bash
# Remove test reports
rm -rf tests/reports/*

# Clear test cache
rm -rf .phpunit.cache/*

# Reset test database
php bin/reset-test-db.php
```

## Contributing

When adding new tests:

1. Follow the existing test structure and naming conventions
2. Ensure tests are isolated and don't depend on external state
3. Add performance assertions for new functionality
4. Update browser compatibility tests for new client-side features
5. Include security tests for user input handling
6. Document test requirements and expected behavior

## Test Coverage Goals

- **Unit Tests**: 95%+ code coverage
- **Integration Tests**: 90%+ workflow coverage
- **Performance Tests**: 100% critical path coverage
- **Browser Tests**: 100% supported browser coverage
- **Security Tests**: 100% input vector coverage

The comprehensive test suite ensures the Reactive PHP Framework meets all functional, performance, and compatibility requirements while maintaining high code quality and security standards.