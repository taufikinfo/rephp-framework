<?php

declare(strict_types=1);

namespace Tests\Core\Console;

use PHPUnit\Framework\TestCase;
use Rephp\Core\Console\GenerateComponentCommand;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

class GenerateComponentCommandTest extends TestCase
{
    private CommandTester $commandTester;
    private string $testDir;

    protected function setUp(): void
    {
        $application = new Application();
        $application->add(new GenerateComponentCommand());
        
        $command = $application->find('generate:component');
        $this->commandTester = new CommandTester($command);
        
        // Create a temporary directory for testing
        $this->testDir = sys_get_temp_dir() . '/rephp_component_test_' . uniqid();
        mkdir($this->testDir, 0755, true);
        
        // Change to test directory
        chdir($this->testDir);
        
        // Create basic project structure
        mkdir('src/Components', 0755, true);
        mkdir('tests/Components', 0755, true);
    }

    protected function tearDown(): void
    {
        // Clean up test directory
        if (file_exists($this->testDir)) {
            $this->removeDirectory($this->testDir);
        }
    }

    public function testGenerateBasicComponent(): void
    {
        $this->commandTester->execute([
            'name' => 'UserCard',
            '--template' => 'basic'
        ]);

        $this->assertEquals(0, $this->commandTester->getStatusCode());
        
        $componentPath = 'src/Components/UserCard.php';
        $this->assertFileExists($componentPath);
        
        $content = file_get_contents($componentPath);
        $this->assertStringContainsString('namespace App\\Components;', $content);
        $this->assertStringContainsString('class UserCard extends Component', $content);
        $this->assertStringContainsString('public function render(): string', $content);
        $this->assertStringContainsString('class="usercard"', $content);
    }

    public function testGenerateFormComponent(): void
    {
        $this->commandTester->execute([
            'name' => 'ContactForm',
            '--template' => 'form'
        ]);

        $this->assertEquals(0, $this->commandTester->getStatusCode());
        
        $componentPath = 'src/Components/ContactForm.php';
        $this->assertFileExists($componentPath);
        
        $content = file_get_contents($componentPath);
        $this->assertStringContainsString('class ContactForm extends Component', $content);
        $this->assertStringContainsString('public function onSubmit(): void', $content);
        $this->assertStringContainsString('public function setValue(string $field, mixed $value): void', $content);
        $this->assertStringContainsString('<form', $content);
    }

    public function testGenerateListComponent(): void
    {
        $this->commandTester->execute([
            'name' => 'ProductList',
            '--template' => 'list'
        ]);

        $this->assertEquals(0, $this->commandTester->getStatusCode());
        
        $componentPath = 'src/Components/ProductList.php';
        $this->assertFileExists($componentPath);
        
        $content = file_get_contents($componentPath);
        $this->assertStringContainsString('class ProductList extends Component', $content);
        $this->assertStringContainsString('public function setItems(array $items): void', $content);
        $this->assertStringContainsString('public function addItem(array $item): void', $content);
        $this->assertStringContainsString('public function removeItem(int $index): void', $content);
    }

    public function testGenerateModalComponent(): void
    {
        $this->commandTester->execute([
            'name' => 'ConfirmModal',
            '--template' => 'modal'
        ]);

        $this->assertEquals(0, $this->commandTester->getStatusCode());
        
        $componentPath = 'src/Components/ConfirmModal.php';
        $this->assertFileExists($componentPath);
        
        $content = file_get_contents($componentPath);
        $this->assertStringContainsString('class ConfirmModal extends Component', $content);
        $this->assertStringContainsString('public function open(): void', $content);
        $this->assertStringContainsString('public function close(): void', $content);
        $this->assertStringContainsString('public function toggle(): void', $content);
        $this->assertStringContainsString('modal-overlay', $content);
    }

    public function testGenerateComponentWithTest(): void
    {
        $this->commandTester->execute([
            'name' => 'TestableComponent',
            '--template' => 'basic',
            '--with-test' => true
        ]);

        $this->assertEquals(0, $this->commandTester->getStatusCode());
        
        // Check component file
        $componentPath = 'src/Components/TestableComponent.php';
        $this->assertFileExists($componentPath);
        
        // Check test file
        $testPath = 'tests/Components/TestableComponentTest.php';
        $this->assertFileExists($testPath);
        
        $testContent = file_get_contents($testPath);
        $this->assertStringContainsString('namespace Tests\\Components;', $testContent);
        $this->assertStringContainsString('class TestableComponentTest extends TestCase', $testContent);
        $this->assertStringContainsString('use App\\Components\\TestableComponent;', $testContent);
        $this->assertStringContainsString('public function testComponentCanBeInstantiated(): void', $testContent);
    }

    public function testGenerateComponentWithNamespace(): void
    {
        $this->commandTester->execute([
            'name' => 'AdminPanel',
            '--namespace' => 'Admin\\Dashboard',
            '--template' => 'basic'
        ]);

        $this->assertEquals(0, $this->commandTester->getStatusCode());
        
        $componentPath = 'src/Components/Admin/Dashboard/AdminPanel.php';
        $this->assertFileExists($componentPath);
        
        $content = file_get_contents($componentPath);
        $this->assertStringContainsString('namespace App\\Components\\Admin\\Dashboard;', $content);
        $this->assertStringContainsString('class AdminPanel extends Component', $content);
    }

    public function testGenerateComponentWithNamespaceAndTest(): void
    {
        $this->commandTester->execute([
            'name' => 'UserProfile',
            '--namespace' => 'User',
            '--template' => 'basic',
            '--with-test' => true
        ]);

        $this->assertEquals(0, $this->commandTester->getStatusCode());
        
        // Check component file
        $componentPath = 'src/Components/User/UserProfile.php';
        $this->assertFileExists($componentPath);
        
        $content = file_get_contents($componentPath);
        $this->assertStringContainsString('namespace App\\Components\\User;', $content);
        
        // Check test file
        $testPath = 'tests/Components/User/UserProfileTest.php';
        $this->assertFileExists($testPath);
        
        $testContent = file_get_contents($testPath);
        $this->assertStringContainsString('namespace Tests\\Components\\User;', $testContent);
        $this->assertStringContainsString('use App\\Components\\User\\UserProfile;', $testContent);
    }

    public function testInvalidComponentName(): void
    {
        $this->commandTester->execute([
            'name' => 'invalid-component-name',
            '--template' => 'basic'
        ]);

        $this->assertEquals(1, $this->commandTester->getStatusCode());
        $this->assertStringContainsString('Invalid component name', $this->commandTester->getDisplay());
    }

    public function testInvalidTemplate(): void
    {
        $this->commandTester->execute([
            'name' => 'ValidComponent',
            '--template' => 'invalid-template'
        ]);

        $this->assertEquals(1, $this->commandTester->getStatusCode());
        $this->assertStringContainsString('Invalid template', $this->commandTester->getDisplay());
    }

    public function testComponentAlreadyExists(): void
    {
        // Create a component first
        $componentPath = 'src/Components/ExistingComponent.php';
        mkdir(dirname($componentPath), 0755, true);
        file_put_contents($componentPath, '<?php // existing component');
        
        $this->commandTester->execute([
            'name' => 'ExistingComponent',
            '--template' => 'basic'
        ]);

        $this->assertEquals(1, $this->commandTester->getStatusCode());
        $this->assertStringContainsString('already exists', $this->commandTester->getDisplay());
    }

    public function testFormComponentHasRequiredMethods(): void
    {
        $this->commandTester->execute([
            'name' => 'RegistrationForm',
            '--template' => 'form'
        ]);

        $componentPath = 'src/Components/RegistrationForm.php';
        $content = file_get_contents($componentPath);
        
        // Check for required form methods
        $this->assertStringContainsString('public function setValue(string $field, mixed $value): void', $content);
        $this->assertStringContainsString('public function setError(string $field, string $error): void', $content);
        $this->assertStringContainsString('public function clearErrors(): void', $content);
        $this->assertStringContainsString('public function onSubmit(): void', $content);
        
        // Check for form HTML structure
        $this->assertStringContainsString('<form', $content);
        $this->assertStringContainsString('onsubmit="onSubmit()"', $content);
        $this->assertStringContainsString('form-group', $content);
    }

    public function testListComponentHasRequiredMethods(): void
    {
        $this->commandTester->execute([
            'name' => 'TaskList',
            '--template' => 'list'
        ]);

        $componentPath = 'src/Components/TaskList.php';
        $content = file_get_contents($componentPath);
        
        // Check for required list methods
        $this->assertStringContainsString('public function setItems(array $items): void', $content);
        $this->assertStringContainsString('public function addItem(array $item): void', $content);
        $this->assertStringContainsString('public function removeItem(int $index): void', $content);
        $this->assertStringContainsString('public function setEmptyMessage(string $message): void', $content);
        
        // Check for list HTML structure
        $this->assertStringContainsString('<ul>', $content);
        $this->assertStringContainsString('list-item', $content);
        $this->assertStringContainsString('onclick="removeItem(', $content);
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