<?php

declare(strict_types=1);

namespace App\Console;

use App\Database\Migrator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'migrate:status', description: 'List every migration as applied or pending')]
final class MigrateStatusCommand extends Command
{
    public function __construct(private readonly Migrator $migrator)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        foreach ($this->migrator->status() as $row) {
            $output->writeln(sprintf('%-8s %s', $row['applied'] ? 'applied' : 'pending', $row['version']));
        }

        return Command::SUCCESS;
    }
}
