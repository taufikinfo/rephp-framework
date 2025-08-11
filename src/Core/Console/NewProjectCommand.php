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
 * Console command to create a new RePHP project
 */
class NewProjectCommand extends Command
{
    protected static $defaultName = 'new';
    protected static $defaultDescription = 'Create a new RePHP project';

    protected function configure(): void
    {
        $this
            ->setDescription('Create a new RePHP project with basic structure')
            ->addArgument(
                'name',
                InputArgument::REQUIRED,
                'Project name'
            )
            ->addOption(
                'directory',
                'd',
                InputOption::VALUE_OPTIONAL,
                'Target directory (defaults to project name)'
            )
            ->addOption(
                'template',
                't',
                InputOption::VALUE_OPTIONAL,
                'Project template (basic, advanced)',
                'basic'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        $projectName = $input->getArgument('name');
        $directory = $input->getOption('directory') ?: $projectName;
        $template = $input->getOption('template');

        $io->title('Creating new RePHP project');

        // Validate project name
        if (!$this->isValidProjectName($projectName)) {
            $io->error('Invalid project name. Use only letters, numbers, hyphens, and underscores.');
            return Command::FAILURE;
        }

        // Check if directory already exists
        if (file_exists($directory)) {
            $io->error("Directory '{$directory}' already exists.");
            return Command::FAILURE;
        }

        try {
            $this->createProjectStructure($directory, $projectName, $template, $io);
            $io->success("Project '{$projectName}' created successfully in '{$directory}'");
            
            $io->section('Next steps:');
            $io->listing([
                "cd {$directory}",
                'composer install',
                './vendor/bin/rephp dev:server'
            ]);
            
        } catch (\Exception $e) {
            $io->error('Failed to create project: ' . $e->getMessage());
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function isValidProjectName(string $name): bool
    {
        return preg_match('/^[a-zA-Z0-9_-]+$/', $name) === 1;
    }

    private function createProjectStructure(string $directory, string $projectName, string $template, SymfonyStyle $io): void
    {
        $io->text('Creating project structure...');
        
        // Create main directories
        $directories = [
            $directory,
            "{$directory}/src",
            "{$directory}/src/Components",
            "{$directory}/src/Pages",
            "{$directory}/templates",
            "{$directory}/public",
            "{$directory}/public/assets",
            "{$directory}/public/assets/css",
            "{$directory}/public/assets/js",
            "{$directory}/tests",
            "{$directory}/tests/Components",
            "{$directory}/tests/Pages"
        ];

        foreach ($directories as $dir) {
            if (!mkdir($dir, 0755, true)) {
                throw new \RuntimeException("Failed to create directory: {$dir}");
            }
        }

        // Create composer.json
        $this->createComposerJson($directory, $projectName);
        
        // Create basic files
        $this->createIndexFile($directory);
        $this->createBasicComponent($directory);
        $this->createBasicPage($directory);
        $this->createConfigFile($directory);
        
        if ($template === 'advanced') {
            $this->createAdvancedTemplate($directory, $io);
        }
        
        $io->text('Project structure created successfully');
    }

    private function createComposerJson(string $directory, string $projectName): void
    {
        $composerData = [
            'name' => strtolower($projectName) . '/rephp-app',
            'description' => 'A RePHP application',
            'type' => 'project',
            'require' => [
                'php' => '>=8.1',
                'rephp/reactive-php-framework' => '^1.0'
            ],
            'require-dev' => [
                'phpunit/phpunit' => '^10.0'
            ],
            'autoload' => [
                'psr-4' => [
                    'App\\' => 'src/'
                ]
            ],
            'autoload-dev' => [
                'psr-4' => [
                    'Tests\\' => 'tests/'
                ]
            ],
            'scripts' => [
                'test' => 'phpunit',
                'serve' => './vendor/bin/rephp dev:server'
            ]
        ];

        file_put_contents(
            "{$directory}/composer.json",
            json_encode($composerData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );
    }

    private function createIndexFile(string $directory): void
    {
        $content = '<?php

declare(strict_types=1);

require_once __DIR__ . \'/vendor/autoload.php\';

use App\Pages\HomePage;
use Rephp\Core\Router;
use Rephp\Core\WebSocketServer;

// Create router and register routes
$router = new Router();
$router->get(\'/\', HomePage::class);

// Start WebSocket server
$server = new WebSocketServer($router);
$server->run(\'localhost\', 8080);
';

        file_put_contents("{$directory}/index.php", $content);
    }

    private function createBasicComponent(string $directory): void
    {
        $content = '<?php

declare(strict_types=1);

namespace App\Components;

use Rephp\Core\Component;

class Counter extends Component
{
    protected int $count = 0;

    public function increment(): void
    {
        $this->count++;
    }

    public function decrement(): void
    {
        $this->count--;
    }

    public function render(): string
    {
        return \'
            <div class="counter">
                <h2>Counter: \' . $this->count . \'</h2>
                <button onclick="increment()">+</button>
                <button onclick="decrement()">-</button>
            </div>
        \';
    }
}
';

        file_put_contents("{$directory}/src/Components/Counter.php", $content);
    }

    private function createBasicPage(string $directory): void
    {
        $content = '<?php

declare(strict_types=1);

namespace App\Pages;

use App\Components\Counter;
use Rephp\Core\Component;

class HomePage extends Component
{
    private Counter $counter;

    public function __construct()
    {
        parent::__construct();
        $this->counter = new Counter();
    }

    public function render(): string
    {
        return \'
            <!DOCTYPE html>
            <html>
            <head>
                <title>Welcome to RePHP</title>
                <link rel="stylesheet" href="/assets/css/style.css">
            </head>
            <body>
                <div class="container">
                    <h1>Welcome to RePHP</h1>
                    <p>Your reactive PHP application is ready!</p>
                    \' . $this->counter->render() . \'
                </div>
                <script src="/assets/js/rephp.js"></script>
            </body>
            </html>
        \';
    }
}
';

        file_put_contents("{$directory}/src/Pages/HomePage.php", $content);
    }

    private function createConfigFile(string $directory): void
    {
        $content = '<?php

declare(strict_types=1);

return [
    \'server\' => [
        \'host\' => \'localhost\',
        \'port\' => 8080,
        \'websocket_port\' => 8081,
    ],
    \'debug\' => true,
    \'session\' => [
        \'lifetime\' => 3600,
        \'cleanup_interval\' => 300,
    ],
    \'security\' => [
        \'csrf_protection\' => true,
        \'input_sanitization\' => true,
    ],
];
';

        file_put_contents("{$directory}/config.php", $content);
    }

    private function createAdvancedTemplate(string $directory, SymfonyStyle $io): void
    {
        $io->text('Creating advanced template files...');
        
        // Create additional directories for advanced template
        $advancedDirs = [
            "{$directory}/src/Services",
            "{$directory}/src/Middleware",
            "{$directory}/database",
            "{$directory}/database/migrations"
        ];

        foreach ($advancedDirs as $dir) {
            mkdir($dir, 0755, true);
        }

        // Create service example
        $serviceContent = '<?php

declare(strict_types=1);

namespace App\Services;

class UserService
{
    public function getUsers(): array
    {
        // Example service implementation
        return [
            [\'id\' => 1, \'name\' => \'John Doe\', \'email\' => \'john@example.com\'],
            [\'id\' => 2, \'name\' => \'Jane Smith\', \'email\' => \'jane@example.com\'],
        ];
    }

    public function getUserById(int $id): ?array
    {
        $users = $this->getUsers();
        foreach ($users as $user) {
            if ($user[\'id\'] === $id) {
                return $user;
            }
        }
        return null;
    }
}
';

        file_put_contents("{$directory}/src/Services/UserService.php", $content);

        // Create middleware example
        $middlewareContent = '<?php

declare(strict_types=1);

namespace App\Middleware;

use Rephp\Core\MiddlewareInterface;

class LoggingMiddleware implements MiddlewareInterface
{
    public function handle(array $request, callable $next): array
    {
        $startTime = microtime(true);
        
        // Log request
        error_log("Request: " . json_encode($request));
        
        $response = $next($request);
        
        $endTime = microtime(true);
        $duration = ($endTime - $startTime) * 1000;
        
        // Log response time
        error_log("Response time: {$duration}ms");
        
        return $response;
    }
}
';

        file_put_contents("{$directory}/src/Middleware/LoggingMiddleware.php", $content);
    }
}