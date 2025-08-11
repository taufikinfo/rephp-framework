<?php

declare(strict_types=1);

namespace Rephp\Core\Console;

use Rephp\Core\DevelopmentServer;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Console command to start the development server
 */
class DevServerCommand extends Command
{
    protected static $defaultName = 'dev:server';
    protected static $defaultDescription = 'Start the development server with hot reload';

    protected function configure(): void
    {
        $this
            ->setDescription('Start the development server with hot reload functionality')
            ->addOption(
                'port',
                'p',
                InputOption::VALUE_OPTIONAL,
                'HTTP server port',
                8080
            )
            ->addOption(
                'ws-port',
                'w',
                InputOption::VALUE_OPTIONAL,
                'WebSocket server port',
                8081
            )
            ->addOption(
                'document-root',
                'd',
                InputOption::VALUE_OPTIONAL,
                'Document root directory',
                '.'
            )
            ->addOption(
                'watch-interval',
                'i',
                InputOption::VALUE_OPTIONAL,
                'File watching interval in seconds',
                1.0
            )
            ->addOption(
                'watch-path',
                null,
                InputOption::VALUE_OPTIONAL | InputOption::VALUE_IS_ARRAY,
                'Additional paths to watch for changes'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        $httpPort = (int) $input->getOption('port');
        $wsPort = (int) $input->getOption('ws-port');
        $documentRoot = (string) $input->getOption('document-root');
        $watchInterval = (float) $input->getOption('watch-interval');
        $additionalWatchPaths = $input->getOption('watch-path') ?? [];

        $io->title('RePHP Development Server');
        
        try {
            $server = new DevelopmentServer($documentRoot, $httpPort, $wsPort);
            $server->setWatchInterval($watchInterval);
            
            // Add additional watch paths
            foreach ($additionalWatchPaths as $path) {
                if (file_exists($path)) {
                    $server->addWatchPath($path);
                    $io->text("Added watch path: {$path}");
                } else {
                    $io->warning("Watch path does not exist: {$path}");
                }
            }
            
            // Handle graceful shutdown
            $this->setupSignalHandlers($server, $io);
            
            $io->success('Starting development server...');
            $server->run();
            
        } catch (\Exception $e) {
            $io->error('Failed to start development server: ' . $e->getMessage());
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /**
     * Setup signal handlers for graceful shutdown
     */
    private function setupSignalHandlers(DevelopmentServer $server, SymfonyStyle $io): void
    {
        if (function_exists('pcntl_signal')) {
            pcntl_signal(SIGINT, function () use ($server, $io) {
                $io->note('Shutting down development server...');
                $server->stop();
                exit(0);
            });
            
            pcntl_signal(SIGTERM, function () use ($server, $io) {
                $io->note('Shutting down development server...');
                $server->stop();
                exit(0);
            });
        }
    }
}