<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * Interface for template engine that handles component rendering
 */
interface TemplateEngineInterface
{
    /**
     * Render a component to HTML
     */
    public function render(Component $component): string;

    /**
     * Bind data to a template string
     */
    public function bindData(string $template, array $data): string;

    /**
     * Extract data bindings from a template
     */
    public function extractBindings(string $template): array;

    /**
     * Parse event handler bindings from template
     */
    public function extractEventBindings(string $template): array;

    /**
     * Process a template with component data and event bindings
     */
    public function processTemplate(string $template, Component $component): string;
}