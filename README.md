# Reactive PHP Framework (RePHP)

A reactive PHP UI framework for building modern web applications with component-based architecture.

## Installation

```bash
composer install
```

## Requirements

- PHP 8.1 or higher
- Composer

## Project Structure

```
src/
├── Core/                 # Core framework classes and interfaces
├── Components/           # User-defined components
└── Services/            # Service classes

templates/               # Template files
assets/
├── js/                 # Client-side JavaScript
└── css/                # CSS files
```

## Getting Started

1. Install dependencies: `composer install`
2. Create your first component by extending `Rephp\Core\Component`
3. Implement the `render()` method to return HTML
4. Use the framework's state management and event handling features

## Documentation

### Getting Started
- [Getting Started Guide](docs/GettingStarted.md) - Complete guide to building your first RePHP application
- [API Documentation](docs/API.md) - Comprehensive API reference
- [Tutorials](docs/Tutorials.md) - Step-by-step tutorials for common use cases

### Deployment
- [Deployment Guide](docs/Deployment.md) - Production deployment and optimization

### Examples
- [Example Applications](examples/README.md) - Sample applications demonstrating framework features
- [Counter App](examples/CounterApp/) - Simple counter with state management
- [Todo App](examples/TodoApp/) - Complete todo list application
- [Chat App](examples/ChatApp/) - Real-time chat application

### Advanced Topics
- [WebSocket Client](docs/WebSocketClient.md) - WebSocket implementation details
- [Event Binding](docs/EventBindingImplementation.md) - Event handling mechanisms
- [DOM Updates](docs/DOMUpdateMechanism.md) - DOM update strategies
- [Navigation](docs/Navigation.md) - Client-side navigation
- [Development Server](docs/DevelopmentServer.md) - Development tools and server
- [Load Testing](docs/LoadTesting.md) - Performance testing guide
- [Concurrent Connections](docs/ConcurrentConnectionHandling.md) - Handling multiple connections