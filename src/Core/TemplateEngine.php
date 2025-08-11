<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * Template engine for rendering components with data binding and event handling
 */
class TemplateEngine implements TemplateEngineInterface
{
    /**
     * Pattern for data binding: {{property}} or {{state.property}}
     */
    private const DATA_BINDING_PATTERN = '/\{\{\s*([a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)*)\s*\}\}/';

    /**
     * Pattern for event binding: @click="methodName" or @input="methodName(param)"
     */
    private const EVENT_BINDING_PATTERN = '/@([a-zA-Z]+)="([^"]+)"/';

    /**
     * Pattern for conditional rendering: {{#if condition}} ... {{/if}}
     */
    private const CONDITIONAL_PATTERN = '/\{\{#if\s+([^}]+)\}\}(.*?)\{\{\/if\}\}/s';

    /**
     * Pattern for loop rendering: {{#each items}} ... {{/each}}
     */
    private const LOOP_PATTERN = '/\{\{#each\s+([^}]+)\}\}(.*?)\{\{\/each\}\}/s';

    /**
     * Render a component to HTML
     */
    public function render(Component $component): string
    {
        $html = $component->render();
        return $this->processTemplate($html, $component);
    }

    /**
     * Bind data to a template string
     */
    public function bindData(string $template, array $data): string
    {
        return preg_replace_callback(
            self::DATA_BINDING_PATTERN,
            function ($matches) use ($data) {
                $property = $matches[1];
                return $this->resolveProperty($property, $data);
            },
            $template
        );
    }

    /**
     * Extract data bindings from a template
     */
    public function extractBindings(string $template): array
    {
        preg_match_all(self::DATA_BINDING_PATTERN, $template, $matches);
        return array_unique($matches[1]);
    }

    /**
     * Parse event handler bindings from template
     */
    public function extractEventBindings(string $template): array
    {
        preg_match_all(self::EVENT_BINDING_PATTERN, $template, $matches, PREG_SET_ORDER);

        $bindings = [];
        foreach ($matches as $match) {
            $event = $match[1];
            $handler = $match[2];

            // Parse method name and parameters
            if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)\s*\((.*?)\)$/', $handler, $methodMatch)) {
                $method = $methodMatch[1];
                $params = $this->parseParameters($methodMatch[2]);
            } else {
                $method = $handler;
                $params = [];
            }

            $bindings[] = [
                'event' => $event,
                'method' => $method,
                'params' => $params
            ];
        }

        return $bindings;
    }

    /**
     * Process a template with component data and event bindings
     */
    public function processTemplate(string $template, Component $component): string
    {
        // First, process event bindings (before other processing that might interfere)
        $template = $this->processEventBindings($template, $component);

        // Then process conditionals and loops
        $template = $this->processConditionals($template, $component);
        $template = $this->processLoops($template, $component);

        // Finally bind data
        $data = $this->prepareComponentData($component);
        $template = $this->bindData($template, $data);

        return $template;
    }

    /**
     * Process conditional rendering blocks
     */
    private function processConditionals(string $template, Component $component): string
    {
        $data = $this->prepareComponentData($component);

        return preg_replace_callback(
            self::CONDITIONAL_PATTERN,
            function ($matches) use ($data) {
                $condition = trim($matches[1]);
                $content = $matches[2];

                $result = $this->evaluateCondition($condition, $data);
                return $result ? $content : '';
            },
            $template
        );
    }

    /**
     * Process loop rendering blocks
     */
    private function processLoops(string $template, Component $component): string
    {
        $data = $this->prepareComponentData($component);

        return preg_replace_callback(
            self::LOOP_PATTERN,
            function ($matches) use ($data) {
                $arrayProperty = trim($matches[1]);
                $itemTemplate = $matches[2];

                $items = $this->resolvePropertyValue($arrayProperty, $data);

                if (!is_array($items)) {
                    return '';
                }

                $output = '';
                foreach ($items as $index => $item) {
                    $itemData = array_merge($data, [
                        'item' => $item,
                        'index' => $index
                    ]);
                    // Process the item template recursively to handle nested bindings
                    $processedTemplate = $this->bindData($itemTemplate, $itemData);
                    $output .= $processedTemplate;
                }

                return $output;
            },
            $template
        );
    }

    /**
     * Process event bindings and add necessary attributes
     */
    private function processEventBindings(string $template, Component $component): string
    {
        $bindings = $this->extractEventBindings($template);

        foreach ($bindings as $binding) {
            $event = $binding['event'];
            $method = $binding['method'];
            $params = $binding['params'];

            // Build the original event attribute string to replace
            if (!empty($params)) {
                // For parameters, we need to reconstruct the original string exactly
                $paramString = '';
                foreach ($params as $i => $param) {
                    if ($i > 0) $paramString .= ', ';
                    if (is_string($param)) {
                        $paramString .= "'{$param}'";
                    } else {
                        $paramString .= $param;
                    }
                }
                $eventAttr = "@{$event}=\"{$method}({$paramString})\"";
            } else {
                $eventAttr = "@{$event}=\"{$method}\"";
            }

            $replacement = sprintf(
                'data-rephp-event="%s" data-rephp-method="%s" data-rephp-component="%s"',
                $event,
                $method,
                $component->getId()
            );

            if (!empty($params)) {
                $replacement .= sprintf(' data-rephp-params="%s"', htmlspecialchars(json_encode($params)));
            }

            $template = str_replace($eventAttr, $replacement, $template);
        }

        return $template;
    }

    /**
     * Prepare component data for template binding
     */
    private function prepareComponentData(Component $component): array
    {
        return [
            'state' => $component->getState(),
            'props' => $component->getProps(),
            'id' => $component->getId(),
            'sessionId' => $component->getSessionId()
        ];
    }

    /**
     * Resolve a property path like "state.count" or "props.title"
     */
    private function resolveProperty(string $property, array $data): string
    {
        $parts = explode('.', $property);
        $value = $data;

        foreach ($parts as $part) {
            if (is_array($value) && array_key_exists($part, $value)) {
                $value = $value[$part];
            } else {
                return "{{{$property}}}"; // Return original if not found
            }
        }

        return $this->formatValue($value);
    }

    /**
     * Format a value for HTML output
     */
    private function formatValue(mixed $value): string
    {
        if (is_null($value)) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_array($value) || is_object($value)) {
            return htmlspecialchars(json_encode($value));
        }

        return htmlspecialchars((string) $value);
    }

    /**
     * Evaluate a condition for conditional rendering
     */
    private function evaluateCondition(string $condition, array $data): bool
    {
        // Simple condition evaluation - can be extended
        // For now, just check if a property exists and is truthy
        $property = trim($condition);

        // Handle negation
        if (str_starts_with($property, '!')) {
            $property = trim(substr($property, 1));
            $value = $this->resolvePropertyValue($property, $data);
            return !$this->isTruthy($value);
        }

        $value = $this->resolvePropertyValue($property, $data);
        return $this->isTruthy($value);
    }

    /**
     * Resolve property value without formatting
     */
    private function resolvePropertyValue(string $property, array $data): mixed
    {
        $parts = explode('.', $property);
        $value = $data;

        foreach ($parts as $part) {
            if (is_array($value) && array_key_exists($part, $value)) {
                $value = $value[$part];
            } else {
                return null;
            }
        }

        return $value;
    }

    /**
     * Check if a value is truthy
     */
    private function isTruthy(mixed $value): bool
    {
        if (is_null($value)) {
            return false;
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return $value != 0;
        }

        if (is_string($value)) {
            return $value !== '';
        }

        if (is_array($value)) {
            return !empty($value);
        }

        return true;
    }

    /**
     * Parse method parameters from string
     */
    private function parseParameters(string $paramString): array
    {
        if (trim($paramString) === '') {
            return [];
        }

        $params = [];
        $parts = explode(',', $paramString);

        foreach ($parts as $part) {
            $part = trim($part);

            // Handle string literals
            if (preg_match('/^["\'](.+)["\']$/', $part, $matches)) {
                $params[] = $matches[1];
            }
            // Handle numbers
            elseif (is_numeric($part)) {
                $params[] = is_float($part) ? (float) $part : (int) $part;
            }
            // Handle booleans
            elseif ($part === 'true') {
                $params[] = true;
            } elseif ($part === 'false') {
                $params[] = false;
            }
            // Handle property references
            else {
                $params[] = $part; // Will be resolved at runtime
            }
        }

        return $params;
    }
}
