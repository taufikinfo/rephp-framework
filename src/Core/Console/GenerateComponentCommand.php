<?php

declare(strict_types=1);

namespace Rephp\Core\Console;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Console command to generate new components
 */
class GenerateComponentCommand extends Command
{
    protected static $defaultName = 'generate:component';
    protected static $defaultDescription = 'Generate a new component';

    protected function configure(): void
    {
        $this
            ->setDescription('Generate a new component with optional template')
            ->addArgument(
                'name',
                InputArgument::REQUIRED,
                'Component name (e.g., UserCard, NavigationMenu)'
            )
            ->addOption(
                'template',
                't',
                InputOption::VALUE_OPTIONAL,
                'Component template (basic, form, list, modal)',
                'basic'
            )
            ->addOption(
                'with-test',
                null,
                InputOption::VALUE_NONE,
                'Generate test file for the component'
            )
            ->addOption(
                'namespace',
                'ns',
                InputOption::VALUE_OPTIONAL,
                'Custom namespace (relative to App\\Components)',
                ''
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        $componentName = $input->getArgument('name');
        $template = $input->getOption('template');
        $withTest = $input->getOption('with-test');
        $namespace = $input->getOption('namespace');

        $io->title('Generating new component');

        // Validate component name
        if (!$this->isValidComponentName($componentName)) {
            $io->error('Invalid component name. Use PascalCase (e.g., UserCard, NavigationMenu).');
            return Command::FAILURE;
        }

        // Validate template
        if (!$this->isValidTemplate($template)) {
            $io->error('Invalid template. Available templates: basic, form, list, modal');
            return Command::FAILURE;
        }

        try {
            $this->generateComponent($componentName, $template, $namespace, $withTest, $io);
            $io->success("Component '{$componentName}' generated successfully");
            
        } catch (\Exception $e) {
            $io->error('Failed to generate component: ' . $e->getMessage());
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function isValidComponentName(string $name): bool
    {
        return preg_match('/^[A-Z][a-zA-Z0-9]*$/', $name) === 1;
    }

    private function isValidTemplate(string $template): bool
    {
        return in_array($template, ['basic', 'form', 'list', 'modal'], true);
    }

    private function generateComponent(string $name, string $template, string $namespace, bool $withTest, SymfonyStyle $io): void
    {
        $io->text("Generating {$template} component: {$name}");
        
        // Determine paths
        $namespacePath = $namespace ? str_replace('\\', '/', $namespace) . '/' : '';
        $componentDir = "src/Components/{$namespacePath}";
        $componentPath = "{$componentDir}{$name}.php";
        
        // Create directory if it doesn't exist
        if (!file_exists($componentDir)) {
            if (!mkdir($componentDir, 0755, true)) {
                throw new \RuntimeException("Failed to create directory: {$componentDir}");
            }
        }

        // Check if component already exists
        if (file_exists($componentPath)) {
            throw new \RuntimeException("Component already exists: {$componentPath}");
        }

        // Generate component content based on template
        $content = $this->generateComponentContent($name, $template, $namespace);
        
        // Write component file
        if (file_put_contents($componentPath, $content) === false) {
            throw new \RuntimeException("Failed to write component file: {$componentPath}");
        }

        $io->text("Created: {$componentPath}");

        // Generate test if requested
        if ($withTest) {
            $this->generateComponentTest($name, $namespace, $io);
        }
    }

    private function generateComponentContent(string $name, string $template, string $namespace): string
    {
        $fullNamespace = 'App\\Components' . ($namespace ? '\\' . $namespace : '');
        
        switch ($template) {
            case 'form':
                return $this->generateFormComponent($name, $fullNamespace);
            case 'list':
                return $this->generateListComponent($name, $fullNamespace);
            case 'modal':
                return $this->generateModalComponent($name, $fullNamespace);
            default:
                return $this->generateBasicComponent($name, $fullNamespace);
        }
    }

    private function generateBasicComponent(string $name, string $namespace): string
    {
        return "<?php

declare(strict_types=1);

namespace {$namespace};

use Rephp\\Core\\Component;

class {$name} extends Component
{
    protected string \$title = '';
    protected string \$content = '';

    public function __construct(string \$title = '', string \$content = '')
    {
        parent::__construct();
        \$this->title = \$title;
        \$this->content = \$content;
    }

    public function setTitle(string \$title): void
    {
        \$this->title = \$title;
    }

    public function setContent(string \$content): void
    {
        \$this->content = \$content;
    }

    public function render(): string
    {
        return '
            <div class=\"" . strtolower($name) . "\">
                <h3>' . \$this->title . '</h3>
                <div class=\"content\">
                    ' . \$this->content . '
                </div>
            </div>
        ';
    }
}
";
    }

    private function generateFormComponent(string $name, string $namespace): string
    {
        return "<?php

declare(strict_types=1);

namespace {$namespace};

use Rephp\\Core\\Component;

class {$name} extends Component
{
    protected array \$fields = [];
    protected array \$values = [];
    protected array \$errors = [];

    public function __construct(array \$fields = [])
    {
        parent::__construct();
        \$this->fields = \$fields;
    }

    public function setValue(string \$field, mixed \$value): void
    {
        \$this->values[\$field] = \$value;
    }

    public function setError(string \$field, string \$error): void
    {
        \$this->errors[\$field] = \$error;
    }

    public function clearErrors(): void
    {
        \$this->errors = [];
    }

    public function onSubmit(): void
    {
        // Override this method to handle form submission
        \$this->clearErrors();
        
        // Example validation
        foreach (\$this->fields as \$field) {
            if (empty(\$this->values[\$field['name']] ?? '')) {
                \$this->setError(\$field['name'], \$field['label'] . ' is required');
            }
        }
    }

    public function render(): string
    {
        \$html = '<form class=\"" . strtolower($name) . "\" onsubmit=\"onSubmit()\">';
        
        foreach (\$this->fields as \$field) {
            \$value = \$this->values[\$field['name']] ?? '';
            \$error = \$this->errors[\$field['name']] ?? '';
            
            \$html .= '
                <div class=\"form-group\">
                    <label for=\"' . \$field['name'] . '\">' . \$field['label'] . '</label>
                    <input 
                        type=\"' . (\$field['type'] ?? 'text') . '\" 
                        id=\"' . \$field['name'] . '\" 
                        name=\"' . \$field['name'] . '\" 
                        value=\"' . htmlspecialchars(\$value) . '\"
                        onchange=\"setValue(\'' . \$field['name'] . '\', this.value)\"
                    />';
            
            if (\$error) {
                \$html .= '<div class=\"error\">' . htmlspecialchars(\$error) . '</div>';
            }
            
            \$html .= '</div>';
        }
        
        \$html .= '
            <button type=\"submit\">Submit</button>
        </form>';
        
        return \$html;
    }
}
";
    }

    private function generateListComponent(string $name, string $namespace): string
    {
        return "<?php

declare(strict_types=1);

namespace {$namespace};

use Rephp\\Core\\Component;

class {$name} extends Component
{
    protected array \$items = [];
    protected string \$emptyMessage = 'No items found';

    public function __construct(array \$items = [])
    {
        parent::__construct();
        \$this->items = \$items;
    }

    public function setItems(array \$items): void
    {
        \$this->items = \$items;
    }

    public function addItem(array \$item): void
    {
        \$this->items[] = \$item;
    }

    public function removeItem(int \$index): void
    {
        if (isset(\$this->items[\$index])) {
            unset(\$this->items[\$index]);
            \$this->items = array_values(\$this->items);
        }
    }

    public function setEmptyMessage(string \$message): void
    {
        \$this->emptyMessage = \$message;
    }

    public function render(): string
    {
        if (empty(\$this->items)) {
            return '
                <div class=\"" . strtolower($name) . " empty\">
                    <p>' . \$this->emptyMessage . '</p>
                </div>
            ';
        }

        \$html = '<div class=\"" . strtolower($name) . "\"><ul>';
        
        foreach (\$this->items as \$index => \$item) {
            \$html .= '
                <li class=\"list-item\" data-index=\"' . \$index . '\">
                    <div class=\"item-content\">';
            
            // Render item content (customize based on your needs)
            if (is_array(\$item)) {
                foreach (\$item as \$key => \$value) {
                    \$html .= '<span class=\"' . \$key . '\">' . htmlspecialchars(\$value) . '</span>';
                }
            } else {
                \$html .= htmlspecialchars(\$item);
            }
            
            \$html .= '
                    </div>
                    <button onclick=\"removeItem(' . \$index . ')\" class=\"remove-btn\">Remove</button>
                </li>';
        }
        
        \$html .= '</ul></div>';
        
        return \$html;
    }
}
";
    }

    private function generateModalComponent(string $name, string $namespace): string
    {
        return "<?php

declare(strict_types=1);

namespace {$namespace};

use Rephp\\Core\\Component;

class {$name} extends Component
{
    protected bool \$isOpen = false;
    protected string \$title = '';
    protected string \$content = '';
    protected bool \$closable = true;

    public function __construct(string \$title = '', string \$content = '')
    {
        parent::__construct();
        \$this->title = \$title;
        \$this->content = \$content;
    }

    public function open(): void
    {
        \$this->isOpen = true;
    }

    public function close(): void
    {
        \$this->isOpen = false;
    }

    public function toggle(): void
    {
        \$this->isOpen = !\$this->isOpen;
    }

    public function setTitle(string \$title): void
    {
        \$this->title = \$title;
    }

    public function setContent(string \$content): void
    {
        \$this->content = \$content;
    }

    public function setClosable(bool \$closable): void
    {
        \$this->closable = \$closable;
    }

    public function render(): string
    {
        if (!\$this->isOpen) {
            return '';
        }

        \$closeButton = \$this->closable ? 
            '<button class=\"modal-close\" onclick=\"close()\">&times;</button>' : '';

        return '
            <div class=\"modal-overlay\" onclick=\"close()\">
                <div class=\"modal " . strtolower($name) . "\" onclick=\"event.stopPropagation()\">
                    <div class=\"modal-header\">
                        <h3 class=\"modal-title\">' . \$this->title . '</h3>
                        ' . \$closeButton . '
                    </div>
                    <div class=\"modal-body\">
                        ' . \$this->content . '
                    </div>
                </div>
            </div>
        ';
    }
}
";
    }

    private function generateComponentTest(string $name, string $namespace, SymfonyStyle $io): void
    {
        $namespacePath = $namespace ? str_replace('\\', '/', $namespace) . '/' : '';
        $testDir = "tests/Components/{$namespacePath}";
        $testPath = "{$testDir}{$name}Test.php";
        
        // Create test directory if it doesn't exist
        if (!file_exists($testDir)) {
            if (!mkdir($testDir, 0755, true)) {
                throw new \RuntimeException("Failed to create test directory: {$testDir}");
            }
        }

        $fullNamespace = 'Tests\\Components' . ($namespace ? '\\' . $namespace : '');
        $componentNamespace = 'App\\Components' . ($namespace ? '\\' . $namespace : '');

        $testContent = "<?php

declare(strict_types=1);

namespace {$fullNamespace};

use {$componentNamespace}\\{$name};
use PHPUnit\\Framework\\TestCase;

class {$name}Test extends TestCase
{
    private {$name} \$component;

    protected function setUp(): void
    {
        \$this->component = new {$name}();
    }

    public function testComponentCanBeInstantiated(): void
    {
        \$this->assertInstanceOf({$name}::class, \$this->component);
    }

    public function testComponentCanRender(): void
    {
        \$output = \$this->component->render();
        \$this->assertIsString(\$output);
        \$this->assertNotEmpty(\$output);
    }

    public function testComponentHasCorrectCssClass(): void
    {
        \$output = \$this->component->render();
        \$this->assertStringContains('" . strtolower($name) . "', \$output);
    }
}
";

        if (file_put_contents($testPath, $testContent) === false) {
            throw new \RuntimeException("Failed to write test file: {$testPath}");
        }

        $io->text("Created test: {$testPath}");
    }
}