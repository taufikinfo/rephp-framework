<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Rephp\Core\ComponentManager;
use Rephp\Core\StateManager;
use Rephp\Core\WebSocketServer;
use Rephp\Core\DebugConsole;
use Rephp\Core\ComponentInspector;
use Rephp\Core\PerformanceProfiler;
use Rephp\Core\DebugIntegration;
use Rephp\Core\DebugWebInterface;
use Rephp\Core\Component;

/**
 * Example component for debugging demonstration
 */
class CounterComponent extends Component
{
    protected array $state = [
        'count' => 0,
        'label' => 'Counter'
    ];

    public function render(): string
    {
        $count = $this->state['count'];
        $label = $this->state['label'];
        
        return <<<HTML
        <div class="counter">
            <h3>{$label}</h3>
            <p>Count: <span id="count">{$count}</span></p>
            <button onclick="increment()">+</button>
            <button onclick="decrement()">-</button>
            <button onclick="reset()">Reset</button>
        </div>
        HTML;
    }

    public function onIncrement(array $data): void
    {
        $this->setState(['count' => $this->state['count'] + 1]);
    }

    public function onDecrement(array $data): void
    {
        $this->setState(['count' => max(0, $this->state['count'] - 1)]);
    }

    public function onReset(array $data): void
    {
        $this->setState(['count' => 0]);
    }
}

/**
 * Debug Console Example
 * 
 * This example demonstrates how to use the debug console and component inspector
 * to monitor and debug reactive PHP components.
 */
class DebugConsoleExample
{
    private DebugIntegration $debugIntegration;
    private DebugWebInterface $webInterface;
    private ComponentManager $componentManager;
    private StateManager $stateManager;

    public function __construct()
    {
        // Initialize core components
        $this->componentManager = new ComponentManager();
        $this->stateManager = new StateManager();
        $webSocketServer = new WebSocketServer();

        // Initialize debug components
        $debugConsole = new DebugConsole($this->componentManager, $this->stateManager);
        $componentInspector = new ComponentInspector(
            $this->componentManager,
            $this->stateManager,
            $debugConsole
        );
        $profiler = new PerformanceProfiler($debugConsole);

        // Initialize debug integration
        $this->debugIntegration = new DebugIntegration(
            $debugConsole,
            $componentInspector,
            $profiler,
            $this->componentManager,
            $this->stateManager,
            $webSocketServer
        );

        // Initialize web interface
        $this->webInterface = new DebugWebInterface($debugConsole, $componentInspector);

        // Register component classes
        $this->componentManager->registerComponentClass(CounterComponent::class);
    }

    public function run(): void
    {
        echo "=== RePHP Debug Console Example ===\n\n";

        // Enable debug mode
        $this->debugIntegration->enableDebug();
        echo "✓ Debug mode enabled\n";

        // Create some components
        echo "\n--- Creating Components ---\n";
        $counter1 = $this->debugIntegration->createComponentWithDebug(
            CounterComponent::class,
            'session1',
            ['label' => 'Main Counter']
        );
        echo "✓ Created counter component: {$counter1->getId()}\n";

        $counter2 = $this->debugIntegration->createComponentWithDebug(
            CounterComponent::class,
            'session1',
            ['label' => 'Secondary Counter']
        );
        echo "✓ Created second counter component: {$counter2->getId()}\n";

        // Render components
        echo "\n--- Rendering Components ---\n";
        $html1 = $this->debugIntegration->renderComponentWithDebug($counter1);
        echo "✓ Rendered counter1\n";

        $html2 = $this->debugIntegration->renderComponentWithDebug($counter2);
        echo "✓ Rendered counter2\n";

        // Simulate user interactions
        echo "\n--- Simulating User Interactions ---\n";
        $this->debugIntegration->handleEventWithDebug($counter1, 'increment', []);
        echo "✓ Incremented counter1\n";

        $this->debugIntegration->handleEventWithDebug($counter1, 'increment', []);
        echo "✓ Incremented counter1 again\n";

        $this->debugIntegration->handleEventWithDebug($counter2, 'increment', []);
        $this->debugIntegration->handleEventWithDebug($counter2, 'increment', []);
        $this->debugIntegration->handleEventWithDebug($counter2, 'increment', []);
        echo "✓ Incremented counter2 three times\n";

        $this->debugIntegration->handleEventWithDebug($counter1, 'decrement', []);
        echo "✓ Decremented counter1\n";

        // Show debug information
        echo "\n--- Debug Information ---\n";
        $this->showDebugStats();
        $this->showComponentInspection($counter1->getId());
        $this->showPerformanceMetrics();
        $this->showEventLog();

        // Demonstrate debug web interface
        echo "\n--- Debug Web Interface ---\n";
        $this->demonstrateWebInterface('session1');

        // Monitor system resources
        echo "\n--- System Resources ---\n";
        $this->showSystemResources();

        echo "\n=== Example Complete ===\n";
    }

    private function showDebugStats(): void
    {
        $debugConsole = $this->debugIntegration->getDebugConsole();
        $stats = $debugConsole->getStats();

        echo "Debug Console Stats:\n";
        echo "  - Enabled: " . ($stats['enabled'] ? 'Yes' : 'No') . "\n";
        echo "  - Event Log Size: {$stats['event_log_size']}\n";
        echo "  - Performance Metrics: {$stats['performance_metrics_count']}\n";
        echo "  - Memory Usage: " . $this->formatBytes($stats['memory_usage']) . "\n";
    }

    private function showComponentInspection(string $componentId): void
    {
        $inspector = $this->debugIntegration->getComponentInspector();
        $inspection = $inspector->inspectComponent($componentId);

        echo "\nComponent Inspection ({$componentId}):\n";
        echo "  - Class: {$inspection['basic']['class']}\n";
        echo "  - Session: {$inspection['basic']['sessionId']}\n";
        echo "  - State: " . json_encode($inspection['state']['current']) . "\n";
        echo "  - Props: " . json_encode($inspection['props']['current']) . "\n";
        echo "  - Event Handlers: " . implode(', ', array_column($inspection['methods'], 'name')) . "\n";
        
        if (isset($inspection['performance']['total_renders'])) {
            echo "  - Total Renders: {$inspection['performance']['total_renders']}\n";
            echo "  - Avg Render Time: " . number_format($inspection['performance']['average_render_time'], 2) . "ms\n";
        }
    }

    private function showPerformanceMetrics(): void
    {
        $profiler = $this->debugIntegration->getPerformanceProfiler();
        $stats = $profiler->getStats();

        echo "\nPerformance Stats:\n";
        echo "  - Total Metrics: {$stats['total_metrics']}\n";
        echo "  - Total Duration: " . number_format($stats['total_duration'], 2) . "ms\n";

        if (!empty($stats['operations'])) {
            echo "  - Operations:\n";
            foreach ($stats['operations'] as $operation => $opStats) {
                echo "    * {$operation}: {$opStats['count']} calls, ";
                echo "avg " . number_format($opStats['average_duration'], 2) . "ms\n";
            }
        }
    }

    private function showEventLog(): void
    {
        $debugConsole = $this->debugIntegration->getDebugConsole();
        $events = $debugConsole->getEventLog();

        echo "\nRecent Events (last 5):\n";
        $recentEvents = array_slice($events, 0, 5);
        
        foreach ($recentEvents as $event) {
            $timestamp = $event['timestamp']->format('H:i:s');
            echo "  - [{$timestamp}] {$event['type']} on {$event['componentId']}\n";
        }
    }

    private function demonstrateWebInterface(string $sessionId): void
    {
        echo "Debug Web Interface Demo:\n";

        // Get dashboard data
        $dashboardData = $this->webInterface->handleRequest('dashboard', ['session_id' => $sessionId]);
        echo "  - Dashboard loaded with " . count($dashboardData['component_tree']) . " components\n";

        // Get events data
        $eventsData = $this->webInterface->handleRequest('events', ['session_id' => $sessionId]);
        echo "  - Events loaded: " . count($eventsData['events']) . " events\n";

        // Get performance data
        $performanceData = $this->webInterface->handleRequest('performance');
        echo "  - Performance loaded: " . count($performanceData['metrics']) . " metrics\n";

        // Generate HTML interface
        $html = $this->webInterface->generateHtml($sessionId);
        echo "  - Generated HTML interface (" . strlen($html) . " bytes)\n";
    }

    private function showSystemResources(): void
    {
        $resources = $this->debugIntegration->monitorSystemResources();

        echo "System Resources:\n";
        echo "  - Memory Usage: " . $this->formatBytes($resources['memory_usage']) . "\n";
        echo "  - Peak Memory: " . $this->formatBytes($resources['peak_memory']) . "\n";
        echo "  - Memory Limit: {$resources['memory_limit']}\n";
        echo "  - Total Components: {$resources['total_components']}\n";
        echo "  - Active Connections: {$resources['active_connections']}\n";
    }

    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        
        $bytes /= pow(1024, $pow);
        
        return round($bytes, 2) . ' ' . $units[$pow];
    }
}

// Run the example
if (php_sapi_name() === 'cli') {
    $example = new DebugConsoleExample();
    $example->run();
} else {
    echo "This example should be run from the command line.\n";
    echo "Usage: php examples/DebugConsoleExample.php\n";
}