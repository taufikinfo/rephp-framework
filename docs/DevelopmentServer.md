# Development Server

The RePHP Development Server provides a complete development environment with built-in WebSocket support, file watching, and hot reload functionality. It's designed to streamline the development process by automatically reloading the browser when files change.

## Features

- **Built-in HTTP Server**: Serves static files and handles HTTP requests
- **WebSocket Support**: Real-time communication for hot reload functionality
- **File Watching**: Monitors file system changes and triggers automatic reloads
- **Hot Reload**: Automatically refreshes the browser when files change
- **AJAX Fallback**: Falls back to AJAX polling when WebSocket is unavailable
- **Configurable**: Customizable ports, watch intervals, and watch paths
- **CLI Interface**: Easy-to-use command-line interface

## Quick Start

### Using the CLI Command

The easiest way to start the development server is using the CLI command:

```bash
# Start with default settings
./bin/rephp dev:server

# Start with custom ports
./bin/rephp dev:server --port=9000 --ws-port=9001

# Start with custom document root
./bin/rephp dev:server --document-root=/path/to/your/project

# Add additional watch paths
./bin/rephp dev:server --watch-path=src --watch-path=templates

# Set custom watch interval (in seconds)
./bin/rephp dev:server --watch-interval=0.5
```

### Using Programmatically

You can also use the development server programmatically in your PHP code:

```php
use Rephp\Core\DevelopmentServer;

$server = new DevelopmentServer(
    documentRoot: './public',
    httpPort: 8080,
    wsPort: 8081
);

// Add additional watch paths
$server->addWatchPath('./src');
$server->addWatchPath('./templates');

// Set watch interval
$server->setWatchInterval(1.0);

// Start the server
$server->run();
```

## Configuration Options

### Constructor Parameters

- `documentRoot` (string): The root directory to serve files from (default: '.')
- `httpPort` (int): Port for the HTTP server (default: 8080)
- `wsPort` (int): Port for the WebSocket server (default: 8081)
- `loop` (LoopInterface): ReactPHP event loop instance (optional)
- `webSocketServer` (WebSocketServerInterface): WebSocket server instance (optional)

### CLI Options

- `--port, -p`: HTTP server port (default: 8080)
- `--ws-port, -w`: WebSocket server port (default: 8081)
- `--document-root, -d`: Document root directory (default: '.')
- `--watch-interval, -i`: File watching interval in seconds (default: 1.0)
- `--watch-path`: Additional paths to watch for changes (can be used multiple times)

## File Watching

The development server automatically watches for changes in the following file types:

- PHP files (*.php)
- HTML files (*.html)
- CSS files (*.css)
- JavaScript files (*.js)
- JSON files (*.json)
- XML files (*.xml)
- YAML files (*.yml, *.yaml)

### Default Watch Paths

By default, the server watches these directories (if they exist):

- `src/` - Source code directory
- `templates/` - Template files
- `assets/` - Static assets
- `examples/` - Example files
- `composer.json` - Composer configuration
- `phpunit.xml` - PHPUnit configuration

### Adding Custom Watch Paths

You can add additional paths to watch:

```php
$server->addWatchPath('/path/to/custom/directory');
$server->addWatchPath('/path/to/specific/file.php');
```

Or via CLI:

```bash
./bin/rephp dev:server --watch-path=custom/dir --watch-path=config/app.php
```

## Hot Reload

The hot reload functionality works by:

1. **File Monitoring**: The server continuously monitors watched files for changes
2. **Change Detection**: When a file is modified, the server detects the change
3. **Client Notification**: The server sends a reload message to all connected clients
4. **Browser Refresh**: The browser automatically refreshes the page

### Client-Side Integration

The development server automatically injects a hot reload script into HTML files:

```html
<script src="/rephp-dev.js"></script>
```

This script:
- Establishes a WebSocket connection to the development server
- Listens for reload messages
- Automatically refreshes the page when changes are detected
- Handles connection failures and reconnection

### Manual Reload Trigger

You can manually trigger a reload for all connected clients:

```php
$server->broadcastReload('Manual reload triggered');
```

## WebSocket Communication

The development server uses WebSocket for real-time communication between the server and browser clients. The WebSocket server:

- Accepts connections on the specified WebSocket port
- Maintains a list of connected clients
- Broadcasts reload messages to all clients
- Handles client disconnections gracefully

### Message Format

WebSocket messages use JSON format:

```json
{
    "type": "reload",
    "reason": "File changed: example.php",
    "timestamp": 1640995200
}
```

## HTTP Server

The built-in HTTP server provides:

- **Static File Serving**: Serves files from the document root
- **MIME Type Detection**: Automatically sets appropriate Content-Type headers
- **Hot Reload Script**: Serves the client-side hot reload script at `/rephp-dev.js`
- **Directory Index**: Serves `index.html` for directory requests
- **404 Handling**: Returns appropriate 404 responses for missing files

### Supported MIME Types

- HTML: `text/html`
- CSS: `text/css`
- JavaScript: `application/javascript`
- JSON: `application/json`
- PHP: `text/plain`
- Images: `image/png`, `image/jpeg`, `image/gif`, `image/svg+xml`
- And more...

## Error Handling

The development server includes comprehensive error handling:

- **Connection Errors**: Gracefully handles WebSocket connection failures
- **File System Errors**: Handles missing files and permission issues
- **Port Conflicts**: Provides clear error messages for port conflicts
- **Graceful Shutdown**: Properly closes connections and cleans up resources

## Performance Considerations

- **Watch Interval**: Lower intervals provide faster change detection but use more CPU
- **File Count**: Large numbers of watched files may impact performance
- **Connection Limit**: The server can handle multiple concurrent WebSocket connections
- **Memory Usage**: File modification times are cached in memory for efficiency

## Examples

### Basic Usage

```php
use Rephp\Core\DevelopmentServer;

$server = new DevelopmentServer();
$server->run();
```

### Advanced Configuration

```php
use Rephp\Core\DevelopmentServer;

$server = new DevelopmentServer(
    documentRoot: './public',
    httpPort: 9000,
    wsPort: 9001
);

$server->setWatchInterval(0.5);
$server->addWatchPath('./config');
$server->addWatchPath('./src');

$server->run();
```

### CLI Usage

```bash
# Basic usage
./bin/rephp dev:server

# Advanced usage
./bin/rephp dev:server \
    --port=9000 \
    --ws-port=9001 \
    --document-root=./public \
    --watch-interval=0.5 \
    --watch-path=config \
    --watch-path=src
```

## Troubleshooting

### Port Already in Use

If you get a "port already in use" error, try different ports:

```bash
./bin/rephp dev:server --port=8081 --ws-port=8082
```

### WebSocket Connection Failed

If WebSocket connections fail:

1. Check firewall settings
2. Verify the WebSocket port is not blocked
3. Try a different WebSocket port
4. Check browser console for error messages

### Files Not Being Watched

If file changes aren't detected:

1. Verify the file extension is supported
2. Check if the file is in a watched directory
3. Add the specific path using `--watch-path`
4. Reduce the watch interval for faster detection

### High CPU Usage

If the server uses too much CPU:

1. Increase the watch interval
2. Reduce the number of watched files
3. Exclude large directories that don't need watching

## Integration with IDEs

The development server works well with popular IDEs and editors:

- **VS Code**: Works with file watching and auto-save
- **PhpStorm**: Compatible with built-in file watchers
- **Sublime Text**: Works with auto-save plugins
- **Vim/Neovim**: Compatible with auto-save configurations

## Security Considerations

The development server is designed for development use only and should not be used in production:

- No authentication or authorization
- Serves files directly from the file system
- No request rate limiting
- No HTTPS support
- Minimal input validation

For production use, deploy your application using a proper web server like Apache or Nginx.