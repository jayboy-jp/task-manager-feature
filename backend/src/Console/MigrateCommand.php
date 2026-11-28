<?php

declare(strict_types=1);

namespace App\Console;

use App\Database\MigrationException;
use App\Database\Migrator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'migrate', description: 'Apply pending database migrations')]
final class MigrateCommand extends Command
{
    public function __construct(private readonly Migrator $migrator)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $applied = $this->migrator->migrate();
        } catch (MigrationException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        foreach ($applied as $version) {
            $output->writeln('Applied ' . $version);
        }
        if ($applied === []) {
            $output->writeln('Nothing to migrate.');
        }

        return Command::SUCCESS;
    }
}
