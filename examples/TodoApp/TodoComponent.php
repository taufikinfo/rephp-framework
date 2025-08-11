<?php

namespace Rephp\Examples\TodoApp;

use Rephp\Core\Component;

/**
 * Todo Application Component
 * 
 * Demonstrates:
 * - State management
 * - Event handling
 * - Dynamic list rendering
 * - Form handling
 */
class TodoComponent extends Component
{
    protected array $state = [
        'todos' => [],
        'newTodo' => '',
        'filter' => 'all' // all, active, completed
    ];

    public function render(): string
    {
        $todos = $this->getFilteredTodos();
        $todoItems = '';
        
        foreach ($todos as $index => $todo) {
            $checkedAttr = $todo['completed'] ? 'checked' : '';
            $completedClass = $todo['completed'] ? 'completed' : '';
            
            $todoItems .= "
                <li class='todo-item {$completedClass}'>
                    <input type='checkbox' {$checkedAttr} 
                           onclick='toggleTodo({$index})' />
                    <span class='todo-text'>{$todo['text']}</span>
                    <button onclick='deleteTodo({$index})' class='delete-btn'>×</button>
                </li>
            ";
        }

        $activeCount = count(array_filter($this->state['todos'], fn($todo) => !$todo['completed']));
        
        return "
            <div class='todo-app'>
                <h1>Todo App - RePHP Example</h1>
                
                <form onsubmit='addTodo(event)' class='add-todo-form'>
                    <input type='text' 
                           value='{$this->state['newTodo']}' 
                           oninput='updateNewTodo(this.value)'
                           placeholder='What needs to be done?' 
                           class='new-todo-input' />
                    <button type='submit'>Add</button>
                </form>
                
                <ul class='todo-list'>
                    {$todoItems}
                </ul>
                
                <div class='todo-footer'>
                    <span class='todo-count'>{$activeCount} items left</span>
                    
                    <div class='filters'>
                        <button onclick='setFilter(\"all\")' 
                                class='" . ($this->state['filter'] === 'all' ? 'active' : '') . "'>
                            All
                        </button>
                        <button onclick='setFilter(\"active\")' 
                                class='" . ($this->state['filter'] === 'active' ? 'active' : '') . "'>
                            Active
                        </button>
                        <button onclick='setFilter(\"completed\")' 
                                class='" . ($this->state['filter'] === 'completed' ? 'active' : '') . "'>
                            Completed
                        </button>
                    </div>
                    
                    <button onclick='clearCompleted()' class='clear-completed'>
                        Clear completed
                    </button>
                </div>
            </div>
        ";
    }

    public function addTodo(): void
    {
        $text = trim($this->state['newTodo']);
        if (!empty($text)) {
            $this->state['todos'][] = [
                'text' => $text,
                'completed' => false,
                'id' => uniqid()
            ];
            $this->state['newTodo'] = '';
        }
    }

    public function updateNewTodo(string $value): void
    {
        $this->state['newTodo'] = $value;
    }

    public function toggleTodo(int $index): void
    {
        if (isset($this->state['todos'][$index])) {
            $this->state['todos'][$index]['completed'] = !$this->state['todos'][$index]['completed'];
        }
    }

    public function deleteTodo(int $index): void
    {
        if (isset($this->state['todos'][$index])) {
            array_splice($this->state['todos'], $index, 1);
        }
    }

    public function setFilter(string $filter): void
    {
        $this->state['filter'] = $filter;
    }

    public function clearCompleted(): void
    {
        $this->state['todos'] = array_filter(
            $this->state['todos'], 
            fn($todo) => !$todo['completed']
        );
        $this->state['todos'] = array_values($this->state['todos']); // Re-index
    }

    private function getFilteredTodos(): array
    {
        switch ($this->state['filter']) {
            case 'active':
                return array_filter($this->state['todos'], fn($todo) => !$todo['completed']);
            case 'completed':
                return array_filter($this->state['todos'], fn($todo) => $todo['completed']);
            default:
                return $this->state['todos'];
        }
    }
}