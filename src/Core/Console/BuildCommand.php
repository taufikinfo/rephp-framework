<?php

declare(strict_types=1);

namespace Rephp\Core\Console;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Console command to build and optimize the project
 */
class BuildCommand extends Command
{
    protected static $defaultName = 'build';
    protected static $defaultDescription = 'Build and optimize the project for production';

    protected function configure(): void
    {
        $this
            ->setDescription('Build and optimize the project for production deployment')
            ->addOption(
                'output',
                'o',
                InputOption::VALUE_OPTIONAL,
                'Output directory for build files',
                'build'
            )
            ->addOption(
                'minify',
                'm',
                InputOption::VALUE_NONE,
                'Minify JavaScript and CSS files'
            )
            ->addOption(
                'optimize-images',
                null,
                InputOption::VALUE_NONE,
                'Optimize image files'
            )
            ->addOption(
                'generate-manifest',
                null,
                InputOption::VALUE_NONE,
                'Generate asset manifest file'
            )
            ->addOption(
                'clean',
                'c',
                InputOption::VALUE_NONE,
                'Clean output directory before build'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        $outputDir = $input->getOption('output');
        $minify = $input->getOption('minify');
        $optimizeImages = $input->getOption('optimize-images');
        $generateManifest = $input->getOption('generate-manifest');
        $clean = $input->getOption('clean');

        $io->title('Building project for production');

        try {
            // Clean output directory if requested
            if ($clean && file_exists($outputDir)) {
                $this->cleanDirectory($outputDir, $io);
            }

            // Create output directory
            $this->createOutputDirectory($outputDir, $io);

            // Copy source files
            $this->copySourceFiles($outputDir, $io);

            // Process assets
            $this->processAssets($outputDir, $minify, $optimizeImages, $io);

            // Generate optimized autoloader
            $this->generateOptimizedAutoloader($outputDir, $io);

            // Generate configuration
            $this->generateProductionConfig($outputDir, $io);

            // Generate manifest if requested
            if ($generateManifest) {
                $this->generateAssetManifest($outputDir, $io);
            }

            // Generate deployment files
            $this->generateDeploymentFiles($outputDir, $io);

            $io->success("Project built successfully in '{$outputDir}' directory");
            
            $io->section('Deployment instructions:');
            $io->listing([
                "Upload the contents of '{$outputDir}' to your web server",
                'Ensure PHP 8.1+ is available',
                'Run: composer install --no-dev --optimize-autoloader',
                'Configure your web server to serve from the public directory',
                'Set appropriate file permissions'
            ]);
            
        } catch (\Exception $e) {
            $io->error('Build failed: ' . $e->getMessage());
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function cleanDirectory(string $directory, SymfonyStyle $io): void
    {
        $io->text("Cleaning output directory: {$directory}");
        
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isDir()) {
                rmdir($file->getRealPath());
            } else {
                unlink($file->getRealPath());
            }
        }
    }

    private function createOutputDirectory(string $outputDir, SymfonyStyle $io): void
    {
        $io->text("Creating output directory: {$outputDir}");
        
        $directories = [
            $outputDir,
            "{$outputDir}/public",
            "{$outputDir}/public/assets",
            "{$outputDir}/public/assets/css",
            "{$outputDir}/public/assets/js",
            "{$outputDir}/src",
            "{$outputDir}/templates",
            "{$outputDir}/config"
        ];

        foreach ($directories as $dir) {
            if (!file_exists($dir)) {
                if (!mkdir($dir, 0755, true)) {
                    throw new \RuntimeException("Failed to create directory: {$dir}");
                }
            }
        }
    }

    private function copySourceFiles(string $outputDir, SymfonyStyle $io): void
    {
        $io->text('Copying source files...');
        
        $filesToCopy = [
            'src' => "{$outputDir}/src",
            'templates' => "{$outputDir}/templates",
            'composer.json' => "{$outputDir}/composer.json",
            'composer.lock' => "{$outputDir}/composer.lock"
        ];

        foreach ($filesToCopy as $source => $destination) {
            if (file_exists($source)) {
                if (is_dir($source)) {
                    $this->copyDirectory($source, $destination);
                } else {
                    copy($source, $destination);
                }
            }
        }

        // Copy index.php if it exists
        if (file_exists('index.php')) {
            copy('index.php', "{$outputDir}/public/index.php");
        }
    }

    private function copyDirectory(string $source, string $destination): void
    {
        if (!file_exists($destination)) {
            mkdir($destination, 0755, true);
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $file) {
            $destPath = $destination . DIRECTORY_SEPARATOR . $iterator->getSubPathName();
            
            if ($file->isDir()) {
                if (!file_exists($destPath)) {
                    mkdir($destPath, 0755, true);
                }
            } else {
                copy($file->getRealPath(), $destPath);
            }
        }
    }

    private function processAssets(string $outputDir, bool $minify, bool $optimizeImages, SymfonyStyle $io): void
    {
        $io->text('Processing assets...');
        
        // Copy CSS files
        if (file_exists('public/assets/css')) {
            $this->processCssFiles($outputDir, $minify, $io);
        }

        // Copy JavaScript files
        if (file_exists('public/assets/js')) {
            $this->processJsFiles($outputDir, $minify, $io);
        }

        // Process images
        if (file_exists('public/assets/images') && $optimizeImages) {
            $this->processImages($outputDir, $io);
        }

        // Copy other assets
        $this->copyOtherAssets($outputDir);
    }

    private function processCssFiles(string $outputDir, bool $minify, SymfonyStyle $io): void
    {
        $cssDir = 'public/assets/css';
        $outputCssDir = "{$outputDir}/public/assets/css";
        
        if (!file_exists($outputCssDir)) {
            mkdir($outputCssDir, 0755, true);
        }

        $cssFiles = glob("{$cssDir}/*.css");
        
        foreach ($cssFiles as $cssFile) {
            $content = file_get_contents($cssFile);
            
            if ($minify) {
                $content = $this->minifyCss($content);
            }
            
            $filename = basename($cssFile);
            file_put_contents("{$outputCssDir}/{$filename}", $content);
        }
    }

    private function processJsFiles(string $outputDir, bool $minify, SymfonyStyle $io): void
    {
        $jsDir = 'public/assets/js';
        $outputJsDir = "{$outputDir}/public/assets/js";
        
        if (!file_exists($outputJsDir)) {
            mkdir($outputJsDir, 0755, true);
        }

        $jsFiles = glob("{$jsDir}/*.js");
        
        foreach ($jsFiles as $jsFile) {
            $content = file_get_contents($jsFile);
            
            if ($minify) {
                $content = $this->minifyJs($content);
            }
            
            $filename = basename($jsFile);
            file_put_contents("{$outputJsDir}/{$filename}", $content);
        }
    }

    private function processImages(string $outputDir, SymfonyStyle $io): void
    {
        $imageDir = 'public/assets/images';
        $outputImageDir = "{$outputDir}/public/assets/images";
        
        if (!file_exists($outputImageDir)) {
            mkdir($outputImageDir, 0755, true);
        }

        // For now, just copy images. In a real implementation,
        // you would use image optimization libraries
        $this->copyDirectory($imageDir, $outputImageDir);
    }

    private function copyOtherAssets(string $outputDir): void
    {
        $assetDirs = ['fonts', 'icons', 'documents'];
        
        foreach ($assetDirs as $dir) {
            $sourceDir = "public/assets/{$dir}";
            if (file_exists($sourceDir)) {
                $this->copyDirectory($sourceDir, "{$outputDir}/public/assets/{$dir}");
            }
        }
    }

    private function minifyCss(string $css): string
    {
        // Basic CSS minification
        $css = preg_replace('/\s+/', ' ', $css);
        $css = preg_replace('/\/\*.*?\*\//', '', $css);
        $css = str_replace(['; ', ' {', '{ ', ' }', '} ', ': '], [';', '{', '{', '}', '}', ':'], $css);
        return trim($css);
    }

    private function minifyJs(string $js): string
    {
        // Basic JavaScript minification (for production, use a proper minifier)
        $js = preg_replace('/\/\*.*?\*\//s', '', $js);
        $js = preg_replace('/\/\/.*$/m', '', $js);
        $js = preg_replace('/\s+/', ' ', $js);
        return trim($js);
    }

    private function generateOptimizedAutoloader(string $outputDir, SymfonyStyle $io): void
    {
        $io->text('Generating optimized autoloader...');
        
        // Create a script to run composer optimization
        $script = "#!/bin/bash\n";
        $script .= "cd " . escapeshellarg($outputDir) . "\n";
        $script .= "composer install --no-dev --optimize-autoloader --no-interaction\n";
        
        file_put_contents("{$outputDir}/optimize-autoloader.sh", $script);
        chmod("{$outputDir}/optimize-autoloader.sh", 0755);
    }

    private function generateProductionConfig(string $outputDir, SymfonyStyle $io): void
    {
        $io->text('Generating production configuration...');
        
        $config = [
            'environment' => 'production',
            'debug' => false,
            'server' => [
                'host' => '0.0.0.0',
                'port' => 8080,
                'websocket_port' => 8081,
            ],
            'session' => [
                'lifetime' => 7200,
                'cleanup_interval' => 600,
            ],
            'security' => [
                'csrf_protection' => true,
                'input_sanitization' => true,
                'rate_limiting' => true,
            ],
            'cache' => [
                'enabled' => true,
                'driver' => 'file',
                'ttl' => 3600,
            ],
            'logging' => [
                'level' => 'error',
                'file' => '/var/log/rephp/app.log',
            ],
        ];

        file_put_contents(
            "{$outputDir}/config/production.php",
            "<?php\n\ndeclare(strict_types=1);\n\nreturn " . var_export($config, true) . ";\n"
        );
    }

    private function generateAssetManifest(string $outputDir, SymfonyStyle $io): void
    {
        $io->text('Generating asset manifest...');
        
        $manifest = [];
        $assetDir = "{$outputDir}/public/assets";
        
        if (file_exists($assetDir)) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($assetDir, \RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $relativePath = str_replace($assetDir . DIRECTORY_SEPARATOR, '', $file->getRealPath());
                    $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', $relativePath);
                    
                    $manifest[$relativePath] = [
                        'path' => "/assets/{$relativePath}",
                        'size' => $file->getSize(),
                        'hash' => md5_file($file->getRealPath()),
                        'modified' => $file->getMTime(),
                    ];
                }
            }
        }

        file_put_contents(
            "{$outputDir}/public/assets/manifest.json",
            json_encode($manifest, JSON_PRETTY_PRINT)
        );
    }

    private function generateDeploymentFiles(string $outputDir, SymfonyStyle $io): void
    {
        $io->text('Generating deployment files...');
        
        // Generate .htaccess for Apache
        $htaccess = "RewriteEngine On\n";
        $htaccess .= "RewriteCond %{REQUEST_FILENAME} !-f\n";
        $htaccess .= "RewriteCond %{REQUEST_FILENAME} !-d\n";
        $htaccess .= "RewriteRule ^(.*)$ index.php [QSA,L]\n";
        
        file_put_contents("{$outputDir}/public/.htaccess", $htaccess);

        // Generate nginx configuration example
        $nginxConfig = "server {\n";
        $nginxConfig .= "    listen 80;\n";
        $nginxConfig .= "    server_name your-domain.com;\n";
        $nginxConfig .= "    root /path/to/your/app/public;\n";
        $nginxConfig .= "    index index.php;\n\n";
        $nginxConfig .= "    location / {\n";
        $nginxConfig .= "        try_files \$uri \$uri/ /index.php?\$query_string;\n";
        $nginxConfig .= "    }\n\n";
        $nginxConfig .= "    location ~ \\.php\$ {\n";
        $nginxConfig .= "        fastcgi_pass unix:/var/run/php/php8.1-fpm.sock;\n";
        $nginxConfig .= "        fastcgi_index index.php;\n";
        $nginxConfig .= "        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;\n";
        $nginxConfig .= "        include fastcgi_params;\n";
        $nginxConfig .= "    }\n";
        $nginxConfig .= "}\n";
        
        file_put_contents("{$outputDir}/nginx.conf.example", $nginxConfig);

        // Generate Docker files
        $this->generateDockerFiles($outputDir);

        // Generate README
        $this->generateDeploymentReadme($outputDir);
    }

    private function generateDockerFiles(string $outputDir): void
    {
        // Dockerfile
        $dockerfile = "FROM php:8.1-fpm\n\n";
        $dockerfile .= "# Install system dependencies\n";
        $dockerfile .= "RUN apt-get update && apt-get install -y \\\n";
        $dockerfile .= "    git \\\n";
        $dockerfile .= "    curl \\\n";
        $dockerfile .= "    libpng-dev \\\n";
        $dockerfile .= "    libonig-dev \\\n";
        $dockerfile .= "    libxml2-dev \\\n";
        $dockerfile .= "    zip \\\n";
        $dockerfile .= "    unzip\n\n";
        $dockerfile .= "# Install PHP extensions\n";
        $dockerfile .= "RUN docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd\n\n";
        $dockerfile .= "# Install Composer\n";
        $dockerfile .= "COPY --from=composer:latest /usr/bin/composer /usr/bin/composer\n\n";
        $dockerfile .= "# Set working directory\n";
        $dockerfile .= "WORKDIR /var/www\n\n";
        $dockerfile .= "# Copy application files\n";
        $dockerfile .= "COPY . /var/www\n\n";
        $dockerfile .= "# Install dependencies\n";
        $dockerfile .= "RUN composer install --no-dev --optimize-autoloader\n\n";
        $dockerfile .= "# Set permissions\n";
        $dockerfile .= "RUN chown -R www-data:www-data /var/www\n";
        
        file_put_contents("{$outputDir}/Dockerfile", $dockerfile);

        // docker-compose.yml
        $dockerCompose = "version: '3.8'\n\n";
        $dockerCompose .= "services:\n";
        $dockerCompose .= "  app:\n";
        $dockerCompose .= "    build: .\n";
        $dockerCompose .= "    ports:\n";
        $dockerCompose .= "      - \"8080:8080\"\n";
        $dockerCompose .= "      - \"8081:8081\"\n";
        $dockerCompose .= "    volumes:\n";
        $dockerCompose .= "      - .:/var/www\n";
        $dockerCompose .= "    environment:\n";
        $dockerCompose .= "      - APP_ENV=production\n";
        
        file_put_contents("{$outputDir}/docker-compose.yml", $dockerCompose);
    }

    private function generateDeploymentReadme(string $outputDir): void
    {
        $readme = "# Deployment Guide\n\n";
        $readme .= "This directory contains the production build of your RePHP application.\n\n";
        $readme .= "## Requirements\n\n";
        $readme .= "- PHP 8.1 or higher\n";
        $readme .= "- Composer\n";
        $readme .= "- Web server (Apache/Nginx)\n\n";
        $readme .= "## Installation\n\n";
        $readme .= "1. Upload all files to your web server\n";
        $readme .= "2. Run: `composer install --no-dev --optimize-autoloader`\n";
        $readme .= "3. Configure your web server to serve from the `public` directory\n";
        $readme .= "4. Set appropriate file permissions\n";
        $readme .= "5. Update configuration in `config/production.php`\n\n";
        $readme .= "## Web Server Configuration\n\n";
        $readme .= "### Apache\n";
        $readme .= "The `.htaccess` file is included in the public directory.\n\n";
        $readme .= "### Nginx\n";
        $readme .= "Use the configuration example in `nginx.conf.example`.\n\n";
        $readme .= "## Docker Deployment\n\n";
        $readme .= "1. Build the image: `docker build -t rephp-app .`\n";
        $readme .= "2. Run with docker-compose: `docker-compose up -d`\n\n";
        $readme .= "## Monitoring\n\n";
        $readme .= "- Check logs in `/var/log/rephp/app.log`\n";
        $readme .= "- Monitor WebSocket connections on port 8081\n";
        $readme .= "- Use the asset manifest for cache busting\n";
        
        file_put_contents("{$outputDir}/DEPLOYMENT.md", $readme);
    }
}