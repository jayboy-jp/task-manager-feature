<?php

declare(strict_types=1);

namespace App\Console;

use App\Config\AppSettings;
use App\Database\Seed\DemoSeeder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'seed', description: 'Create the demo users, tasks and audit entries (refuses in production)')]
final class SeedCommand extends Command
{
    public function __construct(
        private readonly DemoSeeder $seeder,
        private readonly AppSettings $app,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('fresh', null, InputOption::VALUE_NONE, 'Delete the demo accounts (and their tasks) first and recreate everything');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // The demo passwords are public, so this must never run against real data.
        if ($this->app->isProduction()) {
            $output->writeln('<error>Refusing to seed demo data when APP_ENV=production.</error>');

            return Command::FAILURE;
        }

        $result = $this->seeder->seed((bool) $input->getOption('fresh'));

        if (!$result->seeded) {
            $output->writeln('Demo data already present, nothing to do (use --fresh to recreate it).');

            return Command::SUCCESS;
        }

        $output->writeln(sprintf('Seeded %d users, %d tasks and %d audit entries.', $result->users, $result->tasks, $result->auditEntries));

        return Command::SUCCESS;
    }
}
