<?php

namespace Rephp\Examples\CounterApp;

use Rephp\Core\Component;

/**
 * Simple Counter Application Component
 * 
 * Demonstrates:
 * - Basic state management
 * - Event handling
 * - Simple reactive updates
 * - Component lifecycle
 */
class CounterComponent extends Component
{
    protected array $state = [
        'count' => 0,
        'step' => 1,
        'history' => []
    ];

    public function render(): string
    {
        $historyItems = '';
        foreach (array_reverse($this->state['history']) as $entry) {
            $historyItems .= "<li class='history-item'>{$entry}</li>";
        }

        return "
            <div class='counter-app'>
                <h1>Counter App - RePHP Example</h1>
                
                <div class='counter-display'>
                    <div class='count-value'>{$this->state['count']}</div>
                    <div class='count-label'>Current Count</div>
                </div>
                
                <div class='controls'>
                    <button onclick='decrement()' class='btn btn-danger'>
                        - {$this->state['step']}
                    </button>
                    
                    <button onclick='reset()' class='btn btn-secondary'>
                        Reset
                    </button>
                    
                    <button onclick='increment()' class='btn btn-success'>
                        + {$this->state['step']}
                    </button>
                </div>
                
                <div class='step-control'>
                    <label for='step-input'>Step Size:</label>
                    <input type='number' 
                           id='step-input'
                           value='{$this->state['step']}' 
                           oninput='updateStep(this.value)'
                           min='1' 
                           max='100' 
                           class='step-input' />
                </div>
                
                <div class='quick-actions'>
                    <button onclick='addTen()' class='btn btn-info'>+10</button>
                    <button onclick='subtractTen()' class='btn btn-info'>-10</button>
                    <button onclick='double()' class='btn btn-warning'>×2</button>
                    <button onclick='halve()' class='btn btn-warning'>÷2</button>
                </div>
                
                <div class='history-section'>
                    <h3>History</h3>
                    <ul class='history-list'>
                        {$historyItems}
                    </ul>
                    <button onclick='clearHistory()' class='btn btn-outline'>
                        Clear History
                    </button>
                </div>
                
                <div class='stats'>
                    <div class='stat-item'>
                        <span class='stat-label'>Total Operations:</span>
                        <span class='stat-value'>{$this->getTotalOperations()}</span>
                    </div>
                    <div class='stat-item'>
                        <span class='stat-label'>Max Value:</span>
                        <span class='stat-value'>{$this->getMaxValue()}</span>
                    </div>
                    <div class='stat-item'>
                        <span class='stat-label'>Min Value:</span>
                        <span class='stat-value'>{$this->getMinValue()}</span>
                    </div>
                </div>
            </div>
        ";
    }

    public function increment(): void
    {
        $oldValue = $this->state['count'];
        $this->state['count'] += $this->state['step'];
        $this->addToHistory("Incremented by {$this->state['step']}: {$oldValue} → {$this->state['count']}");
    }

    public function decrement(): void
    {
        $oldValue = $this->state['count'];
        $this->state['count'] -= $this->state['step'];
        $this->addToHistory("Decremented by {$this->state['step']}: {$oldValue} → {$this->state['count']}");
    }

    public function reset(): void
    {
        $oldValue = $this->state['count'];
        $this->state['count'] = 0;
        $this->addToHistory("Reset: {$oldValue} → 0");
    }

    public function updateStep(int $step): void
    {
        $step = max(1, min(100, $step)); // Clamp between 1 and 100
        $this->state['step'] = $step;
    }

    public function addTen(): void
    {
        $oldValue = $this->state['count'];
        $this->state['count'] += 10;
        $this->addToHistory("Added 10: {$oldValue} → {$this->state['count']}");
    }

    public function subtractTen(): void
    {
        $oldValue = $this->state['count'];
        $this->state['count'] -= 10;
        $this->addToHistory("Subtracted 10: {$oldValue} → {$this->state['count']}");
    }

    public function double(): void
    {
        $oldValue = $this->state['count'];
        $this->state['count'] *= 2;
        $this->addToHistory("Doubled: {$oldValue} → {$this->state['count']}");
    }

    public function halve(): void
    {
        $oldValue = $this->state['count'];
        $this->state['count'] = intval($this->state['count'] / 2);
        $this->addToHistory("Halved: {$oldValue} → {$this->state['count']}");
    }

    public function clearHistory(): void
    {
        $this->state['history'] = [];
    }

    private function addToHistory(string $operation): void
    {
        $timestamp = date('H:i:s');
        $this->state['history'][] = "[{$timestamp}] {$operation}";
        
        // Keep only last 10 operations
        if (count($this->state['history']) > 10) {
            $this->state['history'] = array_slice($this->state['history'], -10);
        }
    }

    private function getTotalOperations(): int
    {
        return count($this->state['history']);
    }

    private function getMaxValue(): int
    {
        $values = $this->extractValuesFromHistory();
        $values[] = $this->state['count'];
        return empty($values) ? 0 : max($values);
    }

    private function getMinValue(): int
    {
        $values = $this->extractValuesFromHistory();
        $values[] = $this->state['count'];
        return empty($values) ? 0 : min($values);
    }

    private function extractValuesFromHistory(): array
    {
        $values = [];
        foreach ($this->state['history'] as $entry) {
            // Extract numbers from history entries
            if (preg_match_all('/-?\d+/', $entry, $matches)) {
                $values = array_merge($values, array_map('intval', $matches[0]));
            }
        }
        return $values;
    }
}