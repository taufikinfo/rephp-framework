<?php

declare(strict_types=1);

namespace Tests\Core\Console;

use PHPUnit\Framework\TestCase;
use Rephp\Core\Console\NewProjectCommand;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

class NewProjectCommandTest extends TestCase
{
    private CommandTester $commandTester;
    private string $testDir;

    protected function setUp(): void
    {
        $application = new Application();
        $application->add(new NewProjectCommand());
        
        $command = $application->find('new');
        $this->commandTester = new CommandTester($command);
        
        // Create a temporary directory for testing
        $this->testDir = sys_get_temp_dir() . '/rephp_test_' . uniqid();
    }

    protected function tearDown(): void
    {
        // Clean up test directory
        if (file_exists($this->testDir)) {
            $this->removeDirectory($this->testDir);
        }
    }

    public function testCreateBasicProject(): void
    {
        $projectName = 'test-project';
        $projectDir = $this->testDir . '/' . $projectName;
        
        $this->commandTester->execute([
            'name' => $projectName,
            '--directory' => $projectDir,
            '--template' => 'basic'
        ]);

        $this->assertEquals(0, $this->commandTester->getStatusCode());
        
        // Check that project structure was created
        $this->assertDirectoryExists($projectDir);
        $this->assertDirectoryExists($projectDir . '/src');
        $this->assertDirectoryExists($projectDir . '/src/Components');
        $this->assertDirectoryExists($projectDir . '/src/Pages');
        $this->assertDirectoryExists($projectDir . '/public');
        $this->assertDirectoryExists($projectDir . '/templates');
        $this->assertDirectoryExists($projectDir . '/tests');
        
        // Check that files were created
        $this->assertFileExists($projectDir . '/composer.json');
        $this->assertFileExists($projectDir . '/index.php');
        $this->assertFileExists($projectDir . '/config.php');
        $this->assertFileExists($projectDir . '/src/Components/Counter.php');
        $this->assertFileExists($projectDir . '/src/Pages/HomePage.php');
    }

    public function testCreateAdvancedProject(): void
    {
        $projectName = 'advanced-project';
        $projectDir = $this->testDir . '/' . $projectName;
        
        $this->commandTester->execute([
            'name' => $projectName,
            '--directory' => $projectDir,
            '--template' => 'advanced'
        ]);

        $this->assertEquals(0, $this->commandTester->getStatusCode());
        
        // Check advanced template files
        $this->assertFileExists($projectDir . '/src/Services/UserService.php');
        $this->assertFileExists($projectDir . '/src/Middleware/LoggingMiddleware.php');
        $this->assertDirectoryExists($projectDir . '/database');
        $this->assertDirectoryExists($projectDir . '/database/migrations');
    }

    public function testInvalidProjectName(): void
    {
        $this->commandTester->execute([
            'name' => 'invalid project name!',
            '--directory' => $this->testDir . '/invalid'
        ]);

        $this->assertEquals(1, $this->commandTester->getStatusCode());
        $this->assertStringContainsString('Invalid project name', $this->commandTester->getDisplay());
    }

    public function testExistingDirectory(): void
    {
        $projectDir = $this->testDir . '/existing';
        mkdir($projectDir, 0755, true);
        
        $this->commandTester->execute([
            'name' => 'test-project',
            '--directory' => $projectDir
        ]);

        $this->assertEquals(1, $this->commandTester->getStatusCode());
        $this->assertStringContainsString('already', $this->commandTester->getDisplay());
    }

    public function testComposerJsonContent(): void
    {
        $projectName = 'composer-test';
        $projectDir = $this->testDir . '/' . $projectName;
        
        $this->commandTester->execute([
            'name' => $projectName,
            '--directory' => $projectDir
        ]);

        $composerPath = $projectDir . '/composer.json';
        $this->assertFileExists($composerPath);
        
        $composerData = json_decode(file_get_contents($composerPath), true);
        $this->assertIsArray($composerData);
        $this->assertEquals('composer-test/rephp-app', $composerData['name']);
        $this->assertArrayHasKey('require', $composerData);
        $this->assertArrayHasKey('rephp/reactive-php-framework', $composerData['require']);
        $this->assertArrayHasKey('autoload', $composerData);
    }

    public function testGeneratedComponentContent(): void
    {
        $projectName = 'component-test';
        $projectDir = $this->testDir . '/' . $projectName;
        
        $this->commandTester->execute([
            'name' => $projectName,
            '--directory' => $projectDir
        ]);

        $counterPath = $projectDir . '/src/Components/Counter.php';
        $this->assertFileExists($counterPath);
        
        $content = file_get_contents($counterPath);
        $this->assertStringContainsString('namespace App\\Components;', $content);
        $this->assertStringContainsString('class Counter extends Component', $content);
        $this->assertStringContainsString('public function increment()', $content);
        $this->assertStringContainsString('public function decrement()', $content);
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