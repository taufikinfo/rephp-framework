<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * Web interface for the debug console
 */
class DebugWebInterface
{
    private DebugConsole $debugConsole;
    private ComponentInspector $componentInspector;
    private string $baseUrl;

    public function __construct(
        DebugConsole $debugConsole, 
        ComponentInspector $componentInspector,
        string $baseUrl = '/debug'
    ) {
        $this->debugConsole = $debugConsole;
        $this->componentInspector = $componentInspector;
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    /**
     * Handle debug console requests
     */
    public function handleRequest(string $path, array $params = []): array
    {
        $path = trim($path, '/');
        
        switch ($path) {
            case '':
            case 'dashboard':
                return $this->getDashboard($params);
                
            case 'events':
                return $this->getEvents($params);
                
            case 'components':
                return $this->getComponents($params);
                
            case 'component':
                return $this->getComponent($params);
                
            case 'performance':
                return $this->getPerformance($params);
                
            case 'state':
                return $this->getState($params);
                
            case 'export':
                return $this->exportData($params);
                
            case 'clear':
                return $this->clearData($params);
                
            default:
                return ['error' => 'Unknown debug endpoint'];
        }
    }

    /**
     * Get dashboard data
     */
    private function getDashboard(array $params): array
    {
        $sessionId = $params['session_id'] ?? null;
        
        return [
            'stats' => $this->debugConsole->getStats(),
            'recent_events' => $this->debugConsole->getEventLog(['since' => '-1 hour']),
            'component_tree' => $sessionId ? $this->debugConsole->getComponentTree($sessionId) : [],
            'performance_summary' => $this->getPerformanceSummary()
        ];
    }

    /**
     * Get events data
     */
    private function getEvents(array $params): array
    {
        $filters = [];
        
        if (isset($params['session_id'])) {
            $filters['sessionId'] = $params['session_id'];
        }
        
        if (isset($params['component_id'])) {
            $filters['componentId'] = $params['component_id'];
        }
        
        if (isset($params['type'])) {
            $filters['type'] = $params['type'];
        }
        
        if (isset($params['since'])) {
            $filters['since'] = $params['since'];
        }

        return [
            'events' => $this->debugConsole->getEventLog($filters),
            'filters' => $filters
        ];
    }

    /**
     * Get components data
     */
    private function getComponents(array $params): array
    {
        $sessionId = $params['session_id'] ?? null;
        
        if (!$sessionId) {
            return ['error' => 'Session ID required'];
        }

        $componentTree = $this->debugConsole->getComponentTree($sessionId);
        
        return [
            'component_tree' => $componentTree,
            'session_id' => $sessionId
        ];
    }

    /**
     * Get specific component data
     */
    private function getComponent(array $params): array
    {
        $componentId = $params['component_id'] ?? null;
        
        if (!$componentId) {
            return ['error' => 'Component ID required'];
        }

        return $this->componentInspector->inspectComponent($componentId);
    }

    /**
     * Get performance data
     */
    private function getPerformance(array $params): array
    {
        $filters = [];
        
        if (isset($params['operation'])) {
            $filters['operation'] = $params['operation'];
        }
        
        if (isset($params['since'])) {
            $filters['since'] = $params['since'];
        }

        return [
            'metrics' => $this->debugConsole->getPerformanceMetrics($filters),
            'summary' => $this->getPerformanceSummary(),
            'filters' => $filters
        ];
    }

    /**
     * Get state data
     */
    private function getState(array $params): array
    {
        $sessionId = $params['session_id'] ?? null;
        $componentId = $params['component_id'] ?? null;
        
        if (!$sessionId) {
            return ['error' => 'Session ID required'];
        }

        if ($componentId) {
            return [
                'state_history' => $this->debugConsole->getStateHistory($sessionId, $componentId),
                'session_id' => $sessionId,
                'component_id' => $componentId
            ];
        }

        // Return all state for session
        $componentTree = $this->debugConsole->getComponentTree($sessionId);
        $stateData = [];
        
        foreach ($componentTree as $compId => $component) {
            $stateData[$compId] = [
                'current_state' => $component['state'],
                'history' => $this->debugConsole->getStateHistory($sessionId, $compId)
            ];
        }

        return [
            'state_data' => $stateData,
            'session_id' => $sessionId
        ];
    }

    /**
     * Export debug data
     */
    private function exportData(array $params): array
    {
        $sessionId = $params['session_id'] ?? null;
        
        return [
            'export_data' => $this->debugConsole->exportData($sessionId),
            'timestamp' => date('Y-m-d H:i:s'),
            'session_id' => $sessionId
        ];
    }

    /**
     * Clear debug data
     */
    private function clearData(array $params): array
    {
        $sessionId = $params['session_id'] ?? null;
        
        if ($sessionId) {
            $this->debugConsole->clearSession($sessionId);
            $message = "Cleared debug data for session: $sessionId";
        } else {
            $this->debugConsole->clear();
            $message = "Cleared all debug data";
        }

        return [
            'success' => true,
            'message' => $message
        ];
    }

    /**
     * Get performance summary
     */
    private function getPerformanceSummary(): array
    {
        $metrics = $this->debugConsole->getPerformanceMetrics();
        
        if (empty($metrics)) {
            return [];
        }

        $operations = [];
        foreach ($metrics as $metric) {
            $op = $metric['operation'];
            if (!isset($operations[$op])) {
                $operations[$op] = [];
            }
            $operations[$op][] = $metric['duration'];
        }

        $summary = [];
        foreach ($operations as $operation => $durations) {
            $summary[$operation] = [
                'count' => count($durations),
                'average' => array_sum($durations) / count($durations),
                'min' => min($durations),
                'max' => max($durations),
                'total' => array_sum($durations)
            ];
        }

        return $summary;
    }

    /**
     * Generate HTML for debug console
     */
    public function generateHtml(string $sessionId = null): string
    {
        $baseUrl = $this->baseUrl;
        $sessionParam = $sessionId ? "?session_id=$sessionId" : '';
        
        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RePHP Debug Console</title>
    <style>
        {$this->getDebugStyles()}
    </style>
</head>
<body>
    <div id="debug-console">
        <header class="debug-header">
            <h1>RePHP Debug Console</h1>
            <div class="debug-controls">
                <button onclick="refreshData()">Refresh</button>
                <button onclick="clearData()">Clear</button>
                <button onclick="exportData()">Export</button>
            </div>
        </header>
        
        <nav class="debug-nav">
            <button class="nav-btn active" onclick="showTab('dashboard')">Dashboard</button>
            <button class="nav-btn" onclick="showTab('components')">Components</button>
            <button class="nav-btn" onclick="showTab('events')">Events</button>
            <button class="nav-btn" onclick="showTab('performance')">Performance</button>
            <button class="nav-btn" onclick="showTab('state')">State</button>
        </nav>
        
        <main class="debug-content">
            <div id="dashboard-tab" class="debug-tab active">
                <div id="dashboard-content">Loading...</div>
            </div>
            
            <div id="components-tab" class="debug-tab">
                <div id="components-content">Loading...</div>
            </div>
            
            <div id="events-tab" class="debug-tab">
                <div id="events-content">Loading...</div>
            </div>
            
            <div id="performance-tab" class="debug-tab">
                <div id="performance-content">Loading...</div>
            </div>
            
            <div id="state-tab" class="debug-tab">
                <div id="state-content">Loading...</div>
            </div>
        </main>
    </div>
    
    <script>
        {$this->getDebugScript($baseUrl, $sessionId)}
    </script>
</body>
</html>
HTML;
    }

    /**
     * Get debug console CSS styles
     */
    private function getDebugStyles(): string
    {
        return <<<CSS
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    background: #1e1e1e;
    color: #d4d4d4;
    height: 100vh;
    overflow: hidden;
}

#debug-console {
    display: flex;
    flex-direction: column;
    height: 100vh;
}

.debug-header {
    background: #2d2d30;
    padding: 10px 20px;
    border-bottom: 1px solid #3e3e42;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.debug-header h1 {
    color: #569cd6;
    font-size: 18px;
}

.debug-controls button {
    background: #0e639c;
    color: white;
    border: none;
    padding: 6px 12px;
    margin-left: 8px;
    border-radius: 3px;
    cursor: pointer;
    font-size: 12px;
}

.debug-controls button:hover {
    background: #1177bb;
}

.debug-nav {
    background: #252526;
    padding: 0;
    border-bottom: 1px solid #3e3e42;
    display: flex;
}

.nav-btn {
    background: transparent;
    color: #cccccc;
    border: none;
    padding: 12px 20px;
    cursor: pointer;
    border-bottom: 2px solid transparent;
    font-size: 13px;
}

.nav-btn:hover {
    background: #2a2d2e;
}

.nav-btn.active {
    color: #569cd6;
    border-bottom-color: #569cd6;
}

.debug-content {
    flex: 1;
    overflow: hidden;
}

.debug-tab {
    display: none;
    height: 100%;
    overflow-y: auto;
    padding: 20px;
}

.debug-tab.active {
    display: block;
}

.debug-section {
    background: #252526;
    border: 1px solid #3e3e42;
    border-radius: 4px;
    margin-bottom: 20px;
    overflow: hidden;
}

.debug-section-header {
    background: #2d2d30;
    padding: 10px 15px;
    border-bottom: 1px solid #3e3e42;
    font-weight: bold;
    color: #569cd6;
}

.debug-section-content {
    padding: 15px;
}

.component-tree {
    font-family: 'Courier New', monospace;
    font-size: 12px;
}

.component-node {
    margin: 5px 0;
    padding: 5px;
    background: #2d2d30;
    border-radius: 3px;
    cursor: pointer;
}

.component-node:hover {
    background: #3e3e42;
}

.component-id {
    color: #9cdcfe;
}

.component-class {
    color: #4ec9b0;
}

.event-log {
    max-height: 400px;
    overflow-y: auto;
}

.event-item {
    padding: 8px;
    border-bottom: 1px solid #3e3e42;
    font-size: 12px;
}

.event-type {
    color: #dcdcaa;
    font-weight: bold;
}

.event-timestamp {
    color: #808080;
    font-size: 11px;
}

.performance-metric {
    display: flex;
    justify-content: space-between;
    padding: 5px 0;
    border-bottom: 1px solid #3e3e42;
}

.metric-name {
    color: #9cdcfe;
}

.metric-value {
    color: #b5cea8;
}

.state-viewer {
    font-family: 'Courier New', monospace;
    font-size: 12px;
    background: #1e1e1e;
    padding: 10px;
    border-radius: 3px;
    overflow-x: auto;
}

.json-key {
    color: #9cdcfe;
}

.json-string {
    color: #ce9178;
}

.json-number {
    color: #b5cea8;
}

.json-boolean {
    color: #569cd6;
}

.json-null {
    color: #808080;
}

.loading {
    text-align: center;
    padding: 40px;
    color: #808080;
}

.error {
    color: #f44747;
    background: #2d1b1b;
    padding: 10px;
    border-radius: 3px;
    border-left: 3px solid #f44747;
}
CSS;
    }

    /**
     * Get debug console JavaScript
     */
    private function getDebugScript(string $baseUrl, ?string $sessionId): string
    {
        $sessionParam = $sessionId ? "'session_id': '$sessionId'" : '';
        
        return <<<JS
let currentTab = 'dashboard';
let refreshInterval = null;
const baseUrl = '$baseUrl';
const defaultParams = { $sessionParam };

// Initialize debug console
document.addEventListener('DOMContentLoaded', function() {
    loadTabContent('dashboard');
    startAutoRefresh();
});

function showTab(tabName) {
    // Hide all tabs
    document.querySelectorAll('.debug-tab').forEach(tab => {
        tab.classList.remove('active');
    });
    
    // Remove active class from nav buttons
    document.querySelectorAll('.nav-btn').forEach(btn => {
        btn.classList.remove('active');
    });
    
    // Show selected tab
    document.getElementById(tabName + '-tab').classList.add('active');
    event.target.classList.add('active');
    
    currentTab = tabName;
    loadTabContent(tabName);
}

function loadTabContent(tabName) {
    const contentDiv = document.getElementById(tabName + '-content');
    contentDiv.innerHTML = '<div class="loading">Loading...</div>';
    
    const params = new URLSearchParams(defaultParams);
    
    fetch(`\${baseUrl}/\${tabName}?\${params}`)
        .then(response => response.json())
        .then(data => {
            if (data.error) {
                contentDiv.innerHTML = `<div class="error">\${data.error}</div>`;
                return;
            }
            
            switch(tabName) {
                case 'dashboard':
                    renderDashboard(contentDiv, data);
                    break;
                case 'components':
                    renderComponents(contentDiv, data);
                    break;
                case 'events':
                    renderEvents(contentDiv, data);
                    break;
                case 'performance':
                    renderPerformance(contentDiv, data);
                    break;
                case 'state':
                    renderState(contentDiv, data);
                    break;
            }
        })
        .catch(error => {
            contentDiv.innerHTML = `<div class="error">Error loading data: \${error.message}</div>`;
        });
}

function renderDashboard(container, data) {
    const stats = data.stats || {};
    const recentEvents = data.recent_events || [];
    const componentTree = data.component_tree || {};
    
    container.innerHTML = `
        <div class="debug-section">
            <div class="debug-section-header">Statistics</div>
            <div class="debug-section-content">
                <div class="performance-metric">
                    <span class="metric-name">Debug Console Status:</span>
                    <span class="metric-value">\${stats.enabled ? 'Enabled' : 'Disabled'}</span>
                </div>
                <div class="performance-metric">
                    <span class="metric-name">Event Log Size:</span>
                    <span class="metric-value">\${stats.event_log_size || 0}</span>
                </div>
                <div class="performance-metric">
                    <span class="metric-name">Performance Metrics:</span>
                    <span class="metric-value">\${stats.performance_metrics_count || 0}</span>
                </div>
                <div class="performance-metric">
                    <span class="metric-name">Memory Usage:</span>
                    <span class="metric-value">\${formatBytes(stats.memory_usage || 0)}</span>
                </div>
            </div>
        </div>
        
        <div class="debug-section">
            <div class="debug-section-header">Recent Events</div>
            <div class="debug-section-content">
                <div class="event-log">
                    \${recentEvents.slice(0, 10).map(event => `
                        <div class="event-item">
                            <span class="event-type">\${event.type}</span>
                            <span class="event-timestamp">\${formatTimestamp(event.timestamp)}</span>
                            <div>\${event.componentId}</div>
                        </div>
                    `).join('')}
                </div>
            </div>
        </div>
        
        <div class="debug-section">
            <div class="debug-section-header">Component Tree</div>
            <div class="debug-section-content">
                <div class="component-tree">
                    \${renderComponentTree(componentTree)}
                </div>
            </div>
        </div>
    `;
}

function renderComponents(container, data) {
    const componentTree = data.component_tree || {};
    
    container.innerHTML = `
        <div class="debug-section">
            <div class="debug-section-header">Component Tree</div>
            <div class="debug-section-content">
                <div class="component-tree">
                    \${renderComponentTree(componentTree)}
                </div>
            </div>
        </div>
    `;
}

function renderEvents(container, data) {
    const events = data.events || [];
    
    container.innerHTML = `
        <div class="debug-section">
            <div class="debug-section-header">Event Log</div>
            <div class="debug-section-content">
                <div class="event-log">
                    \${events.map(event => `
                        <div class="event-item">
                            <div>
                                <span class="event-type">\${event.type}</span>
                                <span class="event-timestamp">\${formatTimestamp(event.timestamp)}</span>
                            </div>
                            <div>Component: <span class="component-id">\${event.componentId}</span></div>
                            <div>Session: \${event.sessionId}</div>
                            \${event.data ? `<div>Data: \${JSON.stringify(event.data, null, 2)}</div>` : ''}
                        </div>
                    `).join('')}
                </div>
            </div>
        </div>
    `;
}

function renderPerformance(container, data) {
    const metrics = data.metrics || [];
    const summary = data.summary || {};
    
    container.innerHTML = `
        <div class="debug-section">
            <div class="debug-section-header">Performance Summary</div>
            <div class="debug-section-content">
                \${Object.entries(summary).map(([operation, stats]) => `
                    <div class="performance-metric">
                        <span class="metric-name">\${operation}:</span>
                        <span class="metric-value">
                            Avg: \${stats.average.toFixed(2)}ms, 
                            Count: \${stats.count}
                        </span>
                    </div>
                `).join('')}
            </div>
        </div>
        
        <div class="debug-section">
            <div class="debug-section-header">Recent Metrics</div>
            <div class="debug-section-content">
                <div class="event-log">
                    \${metrics.slice(0, 20).map(metric => `
                        <div class="event-item">
                            <div>
                                <span class="event-type">\${metric.operation}</span>
                                <span class="metric-value">\${metric.duration.toFixed(2)}ms</span>
                            </div>
                            <div class="event-timestamp">\${formatTimestamp(metric.timestamp)}</div>
                        </div>
                    `).join('')}
                </div>
            </div>
        </div>
    `;
}

function renderState(container, data) {
    const stateData = data.state_data || {};
    
    container.innerHTML = `
        <div class="debug-section">
            <div class="debug-section-header">Component States</div>
            <div class="debug-section-content">
                \${Object.entries(stateData).map(([componentId, state]) => `
                    <div class="component-node" onclick="toggleComponentState('\${componentId}')">
                        <div class="component-id">\${componentId}</div>
                        <div id="state-\${componentId}" class="state-viewer" style="display: none;">
                            \${formatJSON(state.current_state)}
                        </div>
                    </div>
                `).join('')}
            </div>
        </div>
    `;
}

function renderComponentTree(tree) {
    if (Object.keys(tree).length === 0) {
        return '<div>No components found</div>';
    }
    
    return Object.entries(tree).map(([id, component]) => `
        <div class="component-node" onclick="inspectComponent('\${id}')">
            <span class="component-id">\${id}</span>
            <span class="component-class">(\${component.class})</span>
            \${component.children.length > 0 ? `<div style="margin-left: 20px;">\${component.children.map(child => `<div>\${child.id} (\${child.class})</div>`).join('')}</div>` : ''}
        </div>
    `).join('');
}

function inspectComponent(componentId) {
    const params = new URLSearchParams({...defaultParams, component_id: componentId});
    
    fetch(`\${baseUrl}/component?\${params}`)
        .then(response => response.json())
        .then(data => {
            if (data.error) {
                alert('Error: ' + data.error);
                return;
            }
            
            // Create a popup or modal with component details
            showComponentInspector(data);
        })
        .catch(error => {
            alert('Error inspecting component: ' + error.message);
        });
}

function showComponentInspector(data) {
    const modal = document.createElement('div');
    modal.style.cssText = `
        position: fixed; top: 0; left: 0; width: 100%; height: 100%;
        background: rgba(0,0,0,0.8); z-index: 1000; overflow-y: auto;
        display: flex; align-items: center; justify-content: center;
    `;
    
    modal.innerHTML = `
        <div style="background: #252526; padding: 20px; border-radius: 8px; max-width: 80%; max-height: 80%; overflow-y: auto;">
            <h3 style="color: #569cd6; margin-bottom: 15px;">Component Inspector: \${data.basic.id}</h3>
            <div style="font-family: 'Courier New', monospace; font-size: 12px;">
                <h4 style="color: #dcdcaa;">Basic Info:</h4>
                <pre>\${JSON.stringify(data.basic, null, 2)}</pre>
                
                <h4 style="color: #dcdcaa; margin-top: 15px;">State:</h4>
                <pre>\${JSON.stringify(data.state, null, 2)}</pre>
                
                <h4 style="color: #dcdcaa; margin-top: 15px;">Props:</h4>
                <pre>\${JSON.stringify(data.props, null, 2)}</pre>
                
                <h4 style="color: #dcdcaa; margin-top: 15px;">Methods:</h4>
                <pre>\${JSON.stringify(data.methods, null, 2)}</pre>
            </div>
            <button onclick="this.parentElement.parentElement.remove()" 
                    style="margin-top: 15px; background: #0e639c; color: white; border: none; padding: 8px 16px; border-radius: 3px; cursor: pointer;">
                Close
            </button>
        </div>
    `;
    
    document.body.appendChild(modal);
}

function toggleComponentState(componentId) {
    const stateDiv = document.getElementById('state-' + componentId);
    stateDiv.style.display = stateDiv.style.display === 'none' ? 'block' : 'none';
}

function refreshData() {
    loadTabContent(currentTab);
}

function clearData() {
    if (confirm('Are you sure you want to clear debug data?')) {
        const params = new URLSearchParams(defaultParams);
        
        fetch(`\${baseUrl}/clear?\${params}`, { method: 'POST' })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    refreshData();
                } else {
                    alert('Error clearing data');
                }
            })
            .catch(error => {
                alert('Error: ' + error.message);
            });
    }
}

function exportData() {
    const params = new URLSearchParams(defaultParams);
    
    fetch(`\${baseUrl}/export?\${params}`)
        .then(response => response.json())
        .then(data => {
            const blob = new Blob([data.export_data], { type: 'application/json' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `rephp-debug-\${data.timestamp}.json`;
            a.click();
            URL.revokeObjectURL(url);
        })
        .catch(error => {
            alert('Error exporting data: ' + error.message);
        });
}

function startAutoRefresh() {
    refreshInterval = setInterval(() => {
        if (currentTab === 'dashboard' || currentTab === 'events') {
            refreshData();
        }
    }, 5000); // Refresh every 5 seconds
}

function formatTimestamp(timestamp) {
    if (typeof timestamp === 'object' && timestamp.date) {
        return new Date(timestamp.date).toLocaleString();
    }
    return new Date(timestamp).toLocaleString();
}

function formatBytes(bytes) {
    if (bytes === 0) return '0 Bytes';
    const k = 1024;
    const sizes = ['Bytes', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
}

function formatJSON(obj) {
    return JSON.stringify(obj, null, 2)
        .replace(/"([^"]+)":/g, '<span class="json-key">"$1":</span>')
        .replace(/: "([^"]+)"/g, ': <span class="json-string">"$1"</span>')
        .replace(/: (\d+)/g, ': <span class="json-number">$1</span>')
        .replace(/: (true|false)/g, ': <span class="json-boolean">$1</span>')
        .replace(/: null/g, ': <span class="json-null">null</span>');
}
JS;
    }
}