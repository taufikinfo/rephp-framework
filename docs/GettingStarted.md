# Getting Started with RePHP

Welcome to RePHP (Reactive PHP Framework)! This guide will help you build your first reactive web application using only PHP.

## Table of Contents

1. [Installation](#installation)
2. [Your First Component](#your-first-component)
3. [Understanding State](#understanding-state)
4. [Handling Events](#handling-events)
5. [Building a Complete App](#building-a-complete-app)
6. [Next Steps](#next-steps)

## Installation

### Requirements

- PHP 8.1 or higher
- Composer
- Node.js (for development server)

### Step 1: Create a New Project

```bash
# Create project directory
mkdir my-rephp-app
cd my-rephp-app

# Initialize Composer
composer init

# Install RePHP framework
composer require rephp/framework
```

### Step 2: Project Structure

Create the following directory structure:

```
my-rephp-app/
├── src/
│   └── Components/
├── templates/
├── assets/
│   ├── css/
│   └── js/
├── public/
│   └── index.php
└── composer.json
```

### Step 3: Basic Setup

Create `public/index.php`:

```php
<?php

require_once '../vendor/autoload.php';

use Rephp\Core\Application;
use Rephp\Core\Router;

$app = new Application();
$router = new Router();

// Add your routes here
$router->addRoute('/', 'App\\Components\\HomeComponent');

$app->setRouter($router);
$app->run();
```

## Your First Component

Let's create a simple "Hello World" component.

### Step 1: Create the Component

Create `src/Components/HelloComponent.php`:

```php
<?php

namespace App\Components;

use Rephp\Core\Component;

class HelloComponent extends Component
{
    protected array $state = [
        'name' => 'World',
        'count' => 0
    ];

    public function render(): string
    {
        return "
            <div class='hello-component'>
                <h1>Hello, {$this->state['name']}!</h1>
                <p>Button clicked {$this->state['count']} times</p>
                <button onclick='incrementCount()'>Click me!</button>
            </div>
        ";
    }

    public function incrementCount(): void
    {
        $this->state['count']++;
    }
}
```

### Step 2: Create the HTML Page

Create `public/hello.html`:

```html
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hello RePHP</title>
    <style>
        .hello-component {
            text-align: center;
            padding: 50px;
            font-family: Arial, sans-serif;
        }
        button {
            padding: 10px 20px;
            font-size: 16px;
            background: #007bff;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
        }
        button:hover {
            background: #0056b3;
        }
    </style>
</head>
<body>
    <div id="app"></div>

    <script src="../assets/js/rephp-client.js"></script>
    <script>
        const rephp = new RephpClient('ws://localhost:8080');
        rephp.mount('app', 'App\\Components\\HelloComponent');
    </script>
</body>
</html>
```

### Step 3: Start the Development Server

```bash
# Start the RePHP development server
php vendor/bin/rephp serve --port=8080
```

Open your browser to `http://localhost:8080/hello.html` and you should see your first reactive component!

## Understanding State

State is the heart of reactive components. When state changes, the component automatically re-renders.

### State Basics

```php
class CounterComponent extends Component
{
    protected array $state = [
        'count' => 0,
        'message' => 'Click the button!'
    ];

    public function render(): string
    {
        return "
            <div>
                <h2>{$this->state['message']}</h2>
                <p>Count: {$this->state['count']}</p>
                <button onclick='increment()'>+1</button>
                <button onclick='decrement()'>-1</button>
                <button onclick='reset()'>Reset</button>
            </div>
        ";
    }

    public function increment(): void
    {
        $this->state['count']++;
        $this->updateMessage();
    }

    public function decrement(): void
    {
        $this->state['count']--;
        $this->updateMessage();
    }

    public function reset(): void
    {
        $this->state['count'] = 0;
        $this->state['message'] = 'Counter reset!';
    }

    private function updateMessage(): void
    {
        if ($this->state['count'] > 10) {
            $this->state['message'] = 'Wow, that\'s a lot of clicks!';
        } elseif ($this->state['count'] < 0) {
            $this->state['message'] = 'Going negative!';
        } else {
            $this->state['message'] = 'Keep clicking!';
        }
    }
}
```

### State Best Practices

1. **Initialize state in the constructor or property declaration**
2. **Keep state flat when possible**
3. **Use descriptive property names**
4. **Don't mutate state directly in render methods**

## Handling Events

Events connect user interactions to your PHP methods.

### Basic Event Handling

```php
class FormComponent extends Component
{
    protected array $state = [
        'name' => '',
        'email' => '',
        'message' => '',
        'submitted' => false
    ];

    public function render(): string
    {
        if ($this->state['submitted']) {
            return "<div class='success'>Thank you, {$this->state['name']}!</div>";
        }

        return "
            <form onsubmit='handleSubmit(event)'>
                <div>
                    <label>Name:</label>
                    <input type='text' 
                           value='{$this->state['name']}' 
                           oninput='updateName(this.value)' />
                </div>
                <div>
                    <label>Email:</label>
                    <input type='email' 
                           value='{$this->state['email']}' 
                           oninput='updateEmail(this.value)' />
                </div>
                <div>
                    <label>Message:</label>
                    <textarea oninput='updateMessage(this.value)'>{$this->state['message']}</textarea>
                </div>
                <button type='submit'>Send Message</button>
            </form>
        ";
    }

    public function updateName(string $name): void
    {
        $this->state['name'] = $name;
    }

    public function updateEmail(string $email): void
    {
        $this->state['email'] = $email;
    }

    public function updateMessage(string $message): void
    {
        $this->state['message'] = $message;
    }

    public function handleSubmit(): void
    {
        // Validate form
        if (empty($this->state['name']) || empty($this->state['email'])) {
            return; // Could set error state here
        }

        // Process form (send email, save to database, etc.)
        $this->processForm();

        // Update state
        $this->state['submitted'] = true;
    }

    private function processForm(): void
    {
        // Your form processing logic here
        // e.g., send email, save to database
    }
}
```

### Event Types

RePHP supports all standard HTML events:

- `onclick` - Mouse clicks
- `oninput` - Input changes
- `onchange` - Value changes
- `onsubmit` - Form submissions
- `onkeydown` - Key presses
- `onmouseover` - Mouse hover
- And many more...

## Building a Complete App

Let's build a simple task management app to demonstrate key concepts.

### Step 1: Create the Task Component

```php
<?php

namespace App\Components;

use Rephp\Core\Component;

class TaskManagerComponent extends Component
{
    protected array $state = [
        'tasks' => [],
        'newTask' => '',
        'filter' => 'all' // all, pending, completed
    ];

    public function render(): string
    {
        $filteredTasks = $this->getFilteredTasks();
        $taskList = '';

        foreach ($filteredTasks as $index => $task) {
            $statusClass = $task['completed'] ? 'completed' : 'pending';
            $statusText = $task['completed'] ? 'Completed' : 'Pending';
            $toggleText = $task['completed'] ? 'Mark Pending' : 'Mark Complete';

            $taskList .= "
                <div class='task-item {$statusClass}'>
                    <div class='task-content'>
                        <h3>{$task['title']}</h3>
                        <p>{$task['description']}</p>
                        <span class='status'>{$statusText}</span>
                    </div>
                    <div class='task-actions'>
                        <button onclick='toggleTask({$index})'>{$toggleText}</button>
                        <button onclick='deleteTask({$index})' class='delete'>Delete</button>
                    </div>
                </div>
            ";
        }

        return "
            <div class='task-manager'>
                <h1>Task Manager</h1>
                
                <form onsubmit='addTask(event)' class='add-task-form'>
                    <input type='text' 
                           value='{$this->state['newTask']}' 
                           oninput='updateNewTask(this.value)'
                           placeholder='Enter new task...' 
                           required />
                    <button type='submit'>Add Task</button>
                </form>
                
                <div class='filters'>
                    <button onclick='setFilter(\"all\")' 
                            class='" . ($this->state['filter'] === 'all' ? 'active' : '') . "'>
                        All ({$this->getTotalTasks()})
                    </button>
                    <button onclick='setFilter(\"pending\")' 
                            class='" . ($this->state['filter'] === 'pending' ? 'active' : '') . "'>
                        Pending ({$this->getPendingCount()})
                    </button>
                    <button onclick='setFilter(\"completed\")' 
                            class='" . ($this->state['filter'] === 'completed' ? 'active' : '') . "'>
                        Completed ({$this->getCompletedCount()})
                    </button>
                </div>
                
                <div class='task-list'>
                    {$taskList}
                </div>
            </div>
        ";
    }

    public function updateNewTask(string $task): void
    {
        $this->state['newTask'] = $task;
    }

    public function addTask(): void
    {
        $title = trim($this->state['newTask']);
        if (!empty($title)) {
            $this->state['tasks'][] = [
                'title' => $title,
                'description' => 'Task created on ' . date('Y-m-d H:i:s'),
                'completed' => false,
                'created_at' => time()
            ];
            $this->state['newTask'] = '';
        }
    }

    public function toggleTask(int $index): void
    {
        if (isset($this->state['tasks'][$index])) {
            $this->state['tasks'][$index]['completed'] = !$this->state['tasks'][$index]['completed'];
        }
    }

    public function deleteTask(int $index): void
    {
        if (isset($this->state['tasks'][$index])) {
            array_splice($this->state['tasks'], $index, 1);
        }
    }

    public function setFilter(string $filter): void
    {
        $this->state['filter'] = $filter;
    }

    private function getFilteredTasks(): array
    {
        switch ($this->state['filter']) {
            case 'pending':
                return array_filter($this->state['tasks'], fn($task) => !$task['completed']);
            case 'completed':
                return array_filter($this->state['tasks'], fn($task) => $task['completed']);
            default:
                return $this->state['tasks'];
        }
    }

    private function getTotalTasks(): int
    {
        return count($this->state['tasks']);
    }

    private function getPendingCount(): int
    {
        return count(array_filter($this->state['tasks'], fn($task) => !$task['completed']));
    }

    private function getCompletedCount(): int
    {
        return count(array_filter($this->state['tasks'], fn($task) => $task['completed']));
    }
}
```

### Step 2: Add Styling

Create `assets/css/task-manager.css`:

```css
.task-manager {
    max-width: 800px;
    margin: 0 auto;
    padding: 20px;
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
}

.add-task-form {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
}

.add-task-form input {
    flex: 1;
    padding: 12px;
    border: 2px solid #ddd;
    border-radius: 4px;
    font-size: 16px;
}

.add-task-form button {
    padding: 12px 24px;
    background: #007bff;
    color: white;
    border: none;
    border-radius: 4px;
    cursor: pointer;
}

.filters {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
}

.filters button {
    padding: 8px 16px;
    background: #f8f9fa;
    border: 1px solid #ddd;
    border-radius: 4px;
    cursor: pointer;
}

.filters button.active {
    background: #007bff;
    color: white;
}

.task-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 16px;
    margin-bottom: 10px;
    border: 1px solid #ddd;
    border-radius: 4px;
    background: white;
}

.task-item.completed {
    opacity: 0.7;
    background: #f8f9fa;
}

.task-content h3 {
    margin: 0 0 8px 0;
}

.task-content p {
    margin: 0 0 8px 0;
    color: #666;
    font-size: 14px;
}

.status {
    font-size: 12px;
    padding: 4px 8px;
    border-radius: 12px;
    background: #28a745;
    color: white;
}

.task-item.pending .status {
    background: #ffc107;
    color: #212529;
}

.task-actions {
    display: flex;
    gap: 8px;
}

.task-actions button {
    padding: 6px 12px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    font-size: 12px;
}

.task-actions button:first-child {
    background: #28a745;
    color: white;
}

.task-actions button.delete {
    background: #dc3545;
    color: white;
}
```

### Step 3: Create the HTML Page

Create `public/tasks.html`:

```html
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Task Manager - RePHP</title>
    <link rel="stylesheet" href="../assets/css/task-manager.css">
</head>
<body>
    <div id="app"></div>

    <script src="../assets/js/rephp-client.js"></script>
    <script>
        const rephp = new RephpClient('ws://localhost:8080');
        rephp.mount('app', 'App\\Components\\TaskManagerComponent');
    </script>
</body>
</html>
```

## Next Steps

Congratulations! You've built your first reactive PHP application. Here are some next steps:

### 1. Learn Advanced Features

- **Routing**: Build multi-page applications
- **Component Communication**: Share data between components
- **Database Integration**: Persist data with databases
- **Authentication**: Add user login and permissions

### 2. Explore Examples

Check out the example applications in the `examples/` directory:

- **TodoApp**: Complete todo list with filtering
- **ChatApp**: Real-time chat application
- **CounterApp**: Simple counter with history

### 3. Read the Documentation

- [API Documentation](API.md) - Complete API reference
- [Advanced Guide](AdvancedGuide.md) - Advanced patterns and techniques
- [Deployment Guide](Deployment.md) - Deploy to production

### 4. Join the Community

- GitHub: [github.com/rephp/framework](https://github.com/rephp/framework)
- Discord: [discord.gg/rephp](https://discord.gg/rephp)
- Forum: [forum.rephp.dev](https://forum.rephp.dev)

### 5. Common Patterns

#### Loading States

```php
protected array $state = [
    'data' => [],
    'loading' => false,
    'error' => null
];

public function loadData(): void
{
    $this->state['loading'] = true;
    $this->state['error'] = null;
    
    try {
        $this->state['data'] = $this->fetchDataFromAPI();
    } catch (Exception $e) {
        $this->state['error'] = $e->getMessage();
    } finally {
        $this->state['loading'] = false;
    }
}
```

#### Form Validation

```php
public function validateForm(): array
{
    $errors = [];
    
    if (empty($this->state['name'])) {
        $errors['name'] = 'Name is required';
    }
    
    if (!filter_var($this->state['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Valid email is required';
    }
    
    return $errors;
}
```

#### Conditional Rendering

```php
public function render(): string
{
    if ($this->state['loading']) {
        return "<div class='loading'>Loading...</div>";
    }
    
    if ($this->state['error']) {
        return "<div class='error'>Error: {$this->state['error']}</div>";
    }
    
    return $this->renderContent();
}
```

Happy coding with RePHP! 🚀