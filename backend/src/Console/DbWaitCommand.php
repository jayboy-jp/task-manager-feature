<?php

declare(strict_types=1);

namespace App\Console;

use App\Config\DatabaseSettings;
use App\Database\ConnectionFactory;
use PDOException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** Blocks until the database accepts connections: the first step of the api container's entrypoint. */
#[AsCommand(name: 'db:wait', description: 'Wait until the database accepts connections')]
final class DbWaitCommand extends Command
{
    public function __construct(private readonly DatabaseSettings $settings)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('timeout', null, InputOption::VALUE_REQUIRED, 'Seconds to keep trying', '60');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $timeout = filter_var($input->getOption('timeout'), FILTER_VALIDATE_INT);
        if ($timeout === false || $timeout < 1) {
            $output->writeln('<error>--timeout must be a positive number of seconds.</error>');

            return Command::INVALID;
        }

        $deadline = time() + $timeout;
        while (true) {
            try {
                ConnectionFactory::create($this->settings);
                $output->writeln('Database is ready.');

                return Command::SUCCESS;
            } catch (PDOException $e) {
                if (time() >= $deadline) {
                    $output->writeln(sprintf('<error>Database not reachable after %d seconds: %s</error>', $timeout, $e->getMessage()));

                    return Command::FAILURE;
                }
                $output->writeln('Waiting for the database...');
                sleep(1);
            }
        }
    }
}
