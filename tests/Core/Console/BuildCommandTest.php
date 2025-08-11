<?php

declare(strict_types=1);

namespace Tests\Core\Console;

use PHPUnit\Framework\TestCase;
use Rephp\Core\Console\BuildCommand;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

class BuildCommandTest extends TestCase
{
    private CommandTester $commandTester;
    private string $testDir;
    private string $buildDir;

    protected function setUp(): void
    {
        $application = new Application();
        $application->add(new BuildCommand());
        
        $command = $application->find('build');
        $this->commandTester = new CommandTester($command);
        
        // Create a temporary directory for testing
        $this->testDir = sys_get_temp_dir() . '/rephp_build_test_' . uniqid();
        $this->buildDir = $this->testDir . '/build';
        
        mkdir($this->testDir, 0755, true);
        chdir($this->testDir);
        
        // Create a mock project structure
        $this->createMockProject();
    }

    protected function tearDown(): void
    {
        // Clean up test directory
        if (file_exists($this->testDir)) {
            $this->removeDirectory($this->testDir);
        }
    }

    public function testBasicBuild(): void
    {
        $this->commandTester->execute([
            '--output' => 'build'
        ]);

        $this->assertEquals(0, $this->commandTester->getStatusCode());
        
        // Check that build directory was created
        $this->assertDirectoryExists($this->buildDir);
        $this->assertDirectoryExists($this->buildDir . '/public');
        $this->assertDirectoryExists($this->buildDir . '/src');
        
        // Check that files were copied
        $this->assertFileExists($this->buildDir . '/composer.json');
        $this->assertFileExists($this->buildDir . '/composer.lock');
        $this->assertFileExists($this->buildDir . '/src/Components/BuildTestComponent.php');
        $this->assertFileExists($this->buildDir . '/public/index.php');
    }

    public function testBuildWithClean(): void
    {
        // Create build directory with existing files
        mkdir($this->buildDir, 0755, true);
        file_put_contents($this->buildDir . '/old-file.txt', 'old content');
        
        $this->commandTester->execute([
            '--output' => 'build',
            '--clean' => true
        ]);

        $this->assertEquals(0, $this->commandTester->getStatusCode());
        
        // Check that old file was removed
        $this->assertFileDoesNotExist($this->buildDir . '/old-file.txt');
        
        // Check that new files were created
        $this->assertFileExists($this->buildDir . '/composer.json');
    }

    public function testBuildWithMinification(): void
    {
        $this->commandTester->execute([
            '--output' => 'build',
            '--minify' => true
        ]);

        $this->assertEquals(0, $this->commandTester->getStatusCode());
        
        // Check that CSS and JS files were processed
        $this->assertFileExists($this->buildDir . '/public/assets/css/style.css');
        $this->assertFileExists($this->buildDir . '/public/assets/js/app.js');
        
        // Check that files are minified (basic check)
        $cssContent = file_get_contents($this->buildDir . '/public/assets/css/style.css');
        $jsContent = file_get_contents($this->buildDir . '/public/assets/js/app.js');
        
        // Minified files should have no unnecessary whitespace
        $this->assertStringNotContainsString('  ', $cssContent); // No double spaces
        $this->assertStringNotContainsString('  ', $jsContent); // No double spaces
    }

    public function testBuildWithManifest(): void
    {
        $this->commandTester->execute([
            '--output' => 'build',
            '--generate-manifest' => true
        ]);

        $this->assertEquals(0, $this->commandTester->getStatusCode());
        
        // Check that manifest file was created
        $manifestPath = $this->buildDir . '/public/assets/manifest.json';
        $this->assertFileExists($manifestPath);
        
        $manifest = json_decode(file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest);
        
        // Check that assets are listed in manifest
        $this->assertArrayHasKey('css/style.css', $manifest);
        $this->assertArrayHasKey('js/app.js', $manifest);
        
        // Check manifest structure
        foreach ($manifest as $asset) {
            $this->assertArrayHasKey('path', $asset);
            $this->assertArrayHasKey('size', $asset);
            $this->assertArrayHasKey('hash', $asset);
            $this->assertArrayHasKey('modified', $asset);
        }
    }

    public function testProductionConfigGeneration(): void
    {
        $this->commandTester->execute([
            '--output' => 'build'
        ]);

        $configPath = $this->buildDir . '/config/production.php';
        $this->assertFileExists($configPath);
        
        $config = include $configPath;
        $this->assertIsArray($config);
        
        // Check production settings
        $this->assertEquals('production', $config['environment']);
        $this->assertFalse($config['debug']);
        $this->assertTrue($config['security']['csrf_protection']);
        $this->assertTrue($config['cache']['enabled']);
    }

    public function testDeploymentFilesGeneration(): void
    {
        $this->commandTester->execute([
            '--output' => 'build'
        ]);

        // Check that deployment files were created
        $this->assertFileExists($this->buildDir . '/public/.htaccess');
        $this->assertFileExists($this->buildDir . '/nginx.conf.example');
        $this->assertFileExists($this->buildDir . '/Dockerfile');
        $this->assertFileExists($this->buildDir . '/docker-compose.yml');
        $this->assertFileExists($this->buildDir . '/DEPLOYMENT.md');
        $this->assertFileExists($this->buildDir . '/optimize-autoloader.sh');
        
        // Check .htaccess content
        $htaccessContent = file_get_contents($this->buildDir . '/public/.htaccess');
        $this->assertStringContainsString('RewriteEngine On', $htaccessContent);
        $this->assertStringContainsString('RewriteRule ^(.*)$ index.php', $htaccessContent);
        
        // Check Dockerfile content
        $dockerfileContent = file_get_contents($this->buildDir . '/Dockerfile');
        $this->assertStringContainsString('FROM php:8.1-fpm', $dockerfileContent);
        $this->assertStringContainsString('composer install --no-dev --optimize-autoloader', $dockerfileContent);
    }

    public function testOptimizedAutoloaderScript(): void
    {
        $this->commandTester->execute([
            '--output' => 'build'
        ]);

        $scriptPath = $this->buildDir . '/optimize-autoloader.sh';
        $this->assertFileExists($scriptPath);
        
        $scriptContent = file_get_contents($scriptPath);
        $this->assertStringContainsString('composer install --no-dev --optimize-autoloader', $scriptContent);
        
        // Check that script is executable
        $this->assertTrue(is_executable($scriptPath));
    }

    public function testBuildOutput(): void
    {
        $this->commandTester->execute([
            '--output' => 'build'
        ]);

        $output = $this->commandTester->getDisplay();
        
        // Check that build process messages are displayed
        $this->assertStringContainsString('Building project for production', $output);
        $this->assertStringContainsString('Creating output directory', $output);
        $this->assertStringContainsString('Copying source files', $output);
        $this->assertStringContainsString('Processing assets', $output);
        $this->assertStringContainsString('Project built successfully', $output);
        
        // Check deployment instructions
        $this->assertStringContainsString('Deployment instructions:', $output);
        $this->assertStringContainsString('composer install --no-dev --optimize-autoloader', $output);
    }

    public function testCustomOutputDirectory(): void
    {
        $customBuildDir = $this->testDir . '/custom-build';
        
        $this->commandTester->execute([
            '--output' => 'custom-build'
        ]);

        $this->assertEquals(0, $this->commandTester->getStatusCode());
        $this->assertDirectoryExists($customBuildDir);
        $this->assertFileExists($customBuildDir . '/composer.json');
    }

    public function testAssetProcessing(): void
    {
        $this->commandTester->execute([
            '--output' => 'build',
            '--minify' => true
        ]);

        // Check CSS processing
        $originalCss = file_get_contents('public/assets/css/style.css');
        $processedCss = file_get_contents($this->buildDir . '/public/assets/css/style.css');
        
        // Processed CSS should be smaller (minified)
        $this->assertLessThan(strlen($originalCss), strlen($processedCss));
        
        // Check JS processing
        $originalJs = file_get_contents('public/assets/js/app.js');
        $processedJs = file_get_contents($this->buildDir . '/public/assets/js/app.js');
        
        // Processed JS should be smaller (minified)
        $this->assertLessThan(strlen($originalJs), strlen($processedJs));
    }

    private function createMockProject(): void
    {
        // Create composer.json
        $composerData = [
            'name' => 'test/rephp-app',
            'require' => [
                'php' => '>=8.1',
                'rephp/reactive-php-framework' => '^1.0'
            ]
        ];
        file_put_contents('composer.json', json_encode($composerData, JSON_PRETTY_PRINT));
        file_put_contents('composer.lock', '{}');
        
        // Create source files
        mkdir('src/Components', 0755, true);
        file_put_contents('src/Components/BuildTestComponent.php', '<?php
namespace App\\Components;
use Rephp\\Core\\Component;
class BuildTestComponent extends Component {
    public function render(): string { return "<div>Test</div>"; }
}');
        
        // Create templates
        mkdir('templates', 0755, true);
        file_put_contents('templates/layout.php', '<html><body><?= $content ?></body></html>');
        
        // Create public assets
        mkdir('public/assets/css', 0755, true);
        mkdir('public/assets/js', 0755, true);
        
        file_put_contents('public/assets/css/style.css', '
/* Main styles */
body {
    margin: 0;
    padding: 20px;
    font-family: Arial, sans-serif;
}

.container {
    max-width: 1200px;
    margin: 0 auto;
}
');
        
        file_put_contents('public/assets/js/app.js', '
// Main application JavaScript
function initApp() {
    console.log("App initialized");
    
    // Setup event listeners
    document.addEventListener("DOMContentLoaded", function() {
        console.log("DOM ready");
    });
}

initApp();
');
        
        // Create index.php
        file_put_contents('index.php', '<?php
require_once __DIR__ . "/vendor/autoload.php";
// Application entry point
');
    }

    private function removeDirectory(string $dir): void
    {
        if (!file_exists($dir)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isDir()) {
                rmdir($file->getRealPath());
            } else {
                unlink($file->getRealPath());
            }
        }
        
        rmdir($dir);
    }
}