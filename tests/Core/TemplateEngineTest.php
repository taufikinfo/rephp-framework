<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\TemplateEngine;
use Rephp\Core\Component;

class TemplateEngineTest extends TestCase
{
    private TemplateEngine $engine;
    private TemplateTestComponent $component;

    protected function setUp(): void
    {
        $this->engine = new TemplateEngine();
        $this->component = new TemplateTestComponent(['title' => 'Test Title']);
        $this->component->setState(['count' => 5, 'active' => true, 'items' => ['a', 'b', 'c']]);
    }

    public function testBindDataWithSimpleProperties(): void
    {
        $template = '<h1>{{props.title}}</h1><p>Count: {{state.count}}</p>';
        $data = [
            'props' => ['title' => 'Hello World'],
            'state' => ['count' => 10]
        ];

        $result = $this->engine->bindData($template, $data);

        $this->assertEquals('<h1>Hello World</h1><p>Count: 10</p>', $result);
    }

    public function testBindDataWithMissingProperties(): void
    {
        $template = '<h1>{{props.title}}</h1><p>{{props.missing}}</p>';
        $data = ['props' => ['title' => 'Hello']];

        $result = $this->engine->bindData($template, $data);

        $this->assertEquals('<h1>Hello</h1><p>{{props.missing}}</p>', $result);
    }

    public function testBindDataWithDifferentValueTypes(): void
    {
        $template = '{{string}} {{number}} {{boolean}} {{null}} {{array}}';
        $data = [
            'string' => 'hello',
            'number' => 42,
            'boolean' => true,
            'null' => null,
            'array' => ['a', 'b']
        ];

        $result = $this->engine->bindData($template, $data);

        $this->assertEquals('hello 42 true  [&quot;a&quot;,&quot;b&quot;]', $result);
    }

    public function testExtractBindings(): void
    {
        $template = '<h1>{{props.title}}</h1><p>{{state.count}}</p><span>{{id}}</span>';

        $bindings = $this->engine->extractBindings($template);

        $this->assertCount(3, $bindings);
        $this->assertContains('props.title', $bindings);
        $this->assertContains('state.count', $bindings);
        $this->assertContains('id', $bindings);
    }

    public function testExtractEventBindings(): void
    {
        $template = '<button @click="handleClick">Click</button><input @input="handleInput(value)" />';

        $bindings = $this->engine->extractEventBindings($template);

        $this->assertCount(2, $bindings);

        $this->assertEquals('click', $bindings[0]['event']);
        $this->assertEquals('handleClick', $bindings[0]['method']);
        $this->assertEmpty($bindings[0]['params']);

        $this->assertEquals('input', $bindings[1]['event']);
        $this->assertEquals('handleInput', $bindings[1]['method']);
        $this->assertEquals(['value'], $bindings[1]['params']);
    }

    public function testExtractEventBindingsWithComplexParameters(): void
    {
        $template = '<button @click="handleClick(123, \'hello\', true, false)">Click</button>';

        $bindings = $this->engine->extractEventBindings($template);

        $this->assertCount(1, $bindings);
        $this->assertEquals('click', $bindings[0]['event']);
        $this->assertEquals('handleClick', $bindings[0]['method']);
        $this->assertEquals([123, 'hello', true, false], $bindings[0]['params']);
    }

    public function testProcessTemplate(): void
    {
        $template = '<div><h1>{{props.title}}</h1><p>Count: {{state.count}}</p><button @click="increment">+</button></div>';

        $result = $this->engine->processTemplate($template, $this->component);

        $this->assertStringContainsString('Test Title', $result);
        $this->assertStringContainsString('Count: 5', $result);
        $this->assertStringContainsString('data-rephp-event="click"', $result);
        $this->assertStringContainsString('data-rephp-method="increment"', $result);
        $this->assertStringContainsString('data-rephp-component="' . $this->component->getId() . '"', $result);
    }

    public function testProcessConditionalRendering(): void
    {
        $template = '{{#if state.active}}<p>Active</p>{{/if}}{{#if !state.inactive}}<p>Not Inactive</p>{{/if}}';

        $result = $this->engine->processTemplate($template, $this->component);

        $this->assertStringContainsString('<p>Active</p>', $result);
        $this->assertStringContainsString('<p>Not Inactive</p>', $result);
    }

    public function testProcessConditionalRenderingWithFalseCondition(): void
    {
        $this->component->setState(['active' => false]);
        $template = '{{#if state.active}}<p>Should not appear</p>{{/if}}';

        $result = $this->engine->processTemplate($template, $this->component);

        $this->assertStringNotContainsString('<p>Should not appear</p>', $result);
    }

    public function testProcessLoopRendering(): void
    {
        $template = '<ul>{{#each state.items}}<li>{{item}} ({{index}})</li>{{/each}}</ul>';

        $result = $this->engine->processTemplate($template, $this->component);


        $this->assertStringContainsString('<li>a (0)</li>', $result);
        $this->assertStringContainsString('<li>b (1)</li>', $result);
        $this->assertStringContainsString('<li>c (2)</li>', $result);
    }

    public function testProcessLoopRenderingWithEmptyArray(): void
    {
        $this->component->setState(['items' => []]);
        $template = '<ul>{{#each state.items}}<li>{{item}}</li>{{/each}}</ul>';

        $result = $this->engine->processTemplate($template, $this->component);

        $this->assertEquals('<ul></ul>', $result);
    }

    public function testProcessLoopRenderingWithNonArray(): void
    {
        $this->component->setState(['items' => 'not an array']);
        $template = '<ul>{{#each state.items}}<li>{{item}}</li>{{/each}}</ul>';

        $result = $this->engine->processTemplate($template, $this->component);

        $this->assertEquals('<ul></ul>', $result);
    }

    public function testRenderComponent(): void
    {
        $result = $this->engine->render($this->component);

        $this->assertStringContainsString('Test Title', $result);
        $this->assertStringContainsString('Count: 5', $result);
        $this->assertStringContainsString('data-rephp-event="click"', $result);
    }

    public function testEventBindingWithParameters(): void
    {
        $template = '<button @click="handleClick(123, \'test\')">Click</button>';

        $result = $this->engine->processTemplate($template, $this->component);

        $this->assertStringContainsString('data-rephp-event="click"', $result);
        $this->assertStringContainsString('data-rephp-method="handleClick"', $result);
        $this->assertStringContainsString('data-rephp-params="[123,&quot;test&quot;]"', $result);
    }

    public function testHtmlEscaping(): void
    {
        $this->component->setState(['message' => '<script>alert("xss")</script>']);
        $template = '<p>{{state.message}}</p>';

        $result = $this->engine->processTemplate($template, $this->component);

        $this->assertStringContainsString('&lt;script&gt;', $result);
        $this->assertStringNotContainsString('<script>', $result);
    }

    public function testComplexNestedTemplate(): void
    {
        $this->component->setState([
            'user' => ['name' => 'John', 'active' => true],
            'posts' => [
                ['title' => 'Post 1', 'content' => 'Content 1'],
                ['title' => 'Post 2', 'content' => 'Content 2']
            ]
        ]);

        $template = '
            <div>
                <h1>{{props.title}}</h1>
                {{#if state.user.active}}
                    <p>Welcome, {{state.user.name}}!</p>
                    <div class="posts">
                        {{#each state.posts}}
                            <article>
                                <h2>{{item.title}}</h2>
                                <p>{{item.content}}</p>
                                <button @click="editPost">Edit</button>
                            </article>
                        {{/each}}
                    </div>
                {{/if}}
            </div>
        ';

        $result = $this->engine->processTemplate($template, $this->component);

        $this->assertStringContainsString('Test Title', $result);
        $this->assertStringContainsString('Welcome, John!', $result);
        $this->assertStringContainsString('Post 1', $result);
        $this->assertStringContainsString('Post 2', $result);
        $this->assertStringContainsString('data-rephp-method="editPost"', $result);
    }

    public function testWhitespaceInBindings(): void
    {
        $template = '{{ props.title }} {{  state.count  }}';

        $result = $this->engine->processTemplate($template, $this->component);

        $this->assertStringContainsString('Test Title', $result);
        $this->assertStringContainsString('5', $result);
    }

    public function testMultipleEventBindingsOnSameElement(): void
    {
        $template = '<input @input="handleInput" @blur="handleBlur" @focus="handleFocus" />';

        $bindings = $this->engine->extractEventBindings($template);

        $this->assertCount(3, $bindings);
        $this->assertEquals('input', $bindings[0]['event']);
        $this->assertEquals('blur', $bindings[1]['event']);
        $this->assertEquals('focus', $bindings[2]['event']);
    }
}

/**
 * Test component for template engine testing
 */
class TemplateTestComponent extends Component
{
    protected function initializeState(): void
    {
        $this->state = ['count' => 0, 'active' => false];
    }

    public function render(): string
    {
        return '<div><h1>{{props.title}}</h1><p>Count: {{state.count}}</p><button @click="increment">+</button></div>';
    }

    public function increment(): void
    {
        $this->setState(['count' => $this->getStateProperty('count', 0) + 1]);
    }
}
