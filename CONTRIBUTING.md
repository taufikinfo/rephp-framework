# Contributing to RePHP Framework

Thank you for your interest in contributing to the RePHP Framework! This document provides guidelines and information for contributors.

## Table of Contents

1. [Code of Conduct](#code-of-conduct)
2. [Getting Started](#getting-started)
3. [Development Setup](#development-setup)
4. [Contributing Guidelines](#contributing-guidelines)
5. [Pull Request Process](#pull-request-process)
6. [Issue Reporting](#issue-reporting)

## Code of Conduct

By participating in this project, you agree to abide by our Code of Conduct. Please be respectful and constructive in all interactions.

## Getting Started

1. Fork the repository on GitHub
2. Clone your fork locally
3. Set up the development environment
4. Create a feature branch
5. Make your changes
6. Submit a pull request

## Development Setup

### Prerequisites

- PHP 8.1 or higher
- Composer
- Node.js (for development tools)
- Git

### Installation

```bash
# Clone your fork
git clone https://github.com/YOUR_USERNAME/rephp-framework.git
cd rephp-framework

# Install PHP dependencies
composer install

# Install Node.js dependencies (if applicable)
npm install

# Run tests to ensure everything works
./vendor/bin/phpunit
```

### Development Server

```bash
# Start the development server
php vendor/bin/rephp serve --port=8080

# Run tests
./vendor/bin/phpunit

# Run code style checks
./vendor/bin/php-cs-fixer fix --dry-run
```

## Contributing Guidelines

### Code Style

- Follow PSR-12 coding standards
- Use meaningful variable and method names
- Add PHPDoc comments for all public methods
- Keep methods focused and small
- Use type hints wherever possible

### Testing

- Write unit tests for new functionality
- Ensure all tests pass before submitting
- Aim for high test coverage
- Include integration tests for complex features

### Documentation

- Update documentation for new features
- Include code examples in documentation
- Update the CHANGELOG.md file
- Add inline comments for complex logic

## Pull Request Process

1. **Create a Feature Branch**
   ```bash
   git checkout -b feature/your-feature-name
   ```

2. **Make Your Changes**
   - Write clean, well-documented code
   - Add or update tests as needed
   - Update documentation

3. **Test Your Changes**
   ```bash
   ./vendor/bin/phpunit
   ./vendor/bin/php-cs-fixer fix
   ```

4. **Commit Your Changes**
   ```bash
   git add .
   git commit -m "Add feature: your feature description"
   ```

5. **Push to Your Fork**
   ```bash
   git push origin feature/your-feature-name
   ```

6. **Create Pull Request**
   - Go to GitHub and create a pull request
   - Provide a clear description of changes
   - Reference any related issues
   - Wait for review and address feedback

### Pull Request Requirements

- [ ] Code follows PSR-12 standards
- [ ] All tests pass
- [ ] Documentation is updated
- [ ] CHANGELOG.md is updated
- [ ] No breaking changes (or clearly documented)
- [ ] Feature is covered by tests

## Issue Reporting

### Bug Reports

When reporting bugs, please include:

- PHP version
- Operating system
- Steps to reproduce
- Expected behavior
- Actual behavior
- Error messages (if any)
- Code samples (if applicable)

### Feature Requests

When requesting features, please include:

- Clear description of the feature
- Use case and motivation
- Proposed API (if applicable)
- Examples of how it would be used

### Issue Labels

- `bug` - Something isn't working
- `enhancement` - New feature or request
- `documentation` - Improvements to documentation
- `good first issue` - Good for newcomers
- `help wanted` - Extra attention is needed

## Development Guidelines

### Architecture Principles

- **Component-Based**: Everything should be a component
- **Reactive**: State changes should trigger updates automatically
- **Type Safety**: Use PHP 8+ features for better type safety
- **Performance**: Optimize for real-world usage
- **Developer Experience**: Make it easy and enjoyable to use

### Adding New Features

1. **Discuss First**: Open an issue to discuss major features
2. **Start Small**: Begin with a minimal implementation
3. **Iterate**: Improve based on feedback
4. **Document**: Provide comprehensive documentation
5. **Test**: Ensure thorough test coverage

### Core Components

- **Component System**: Base classes and interfaces
- **State Management**: Reactive state handling
- **Event System**: Event binding and handling
- **WebSocket Server**: Real-time communication
- **Router**: URL routing and navigation
- **Template Engine**: HTML rendering and data binding

## Release Process

1. Update version numbers
2. Update CHANGELOG.md
3. Create release branch
4. Run full test suite
5. Create GitHub release
6. Update documentation
7. Announce release

## Getting Help

- **Documentation**: Check the [docs](docs/) directory
- **Examples**: Look at [examples](examples/) for usage patterns
- **Issues**: Search existing issues on GitHub
- **Discussions**: Use GitHub Discussions for questions

## Recognition

Contributors will be recognized in:

- CONTRIBUTORS.md file
- Release notes
- Documentation credits
- GitHub contributors list

Thank you for contributing to RePHP Framework! 🚀