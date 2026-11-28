<?php

declare(strict_types=1);

namespace App\Console;

use App\Config\AppSettings;
use App\Database\Seed\BulkSeeder;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'seed:bulk', description: 'Load a large synthetic data set for the EXPLAIN evidence (refuses in production)')]
final class SeedBulkCommand extends Command
{
    public function __construct(
        private readonly BulkSeeder $seeder,
        private readonly AppSettings $app,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('users', null, InputOption::VALUE_REQUIRED, 'Regular users to create', '2000')
            ->addOption('tasks', null, InputOption::VALUE_REQUIRED, 'Tasks to create', '200000')
            ->addOption('audit-logs', null, InputOption::VALUE_REQUIRED, 'Audit rows to create', '20000')
            ->addOption('batch', null, InputOption::VALUE_REQUIRED, 'Rows per INSERT ... SELECT statement and transaction', '1000');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($this->app->isProduction()) {
            $output->writeln('<error>Refusing to load bulk data when APP_ENV=production.</error>');

            return Command::FAILURE;
        }

        $progress = static function (string $table, int $done, int $total) use ($output): void {
            if ($done === $total || $done % 10000 === 0) {
                $output->writeln(sprintf('  %s: %d / %d', $table, $done, $total), OutputInterface::VERBOSITY_VERBOSE);
            }
        };

        try {
            $result = $this->seeder->seed(
                $this->intOption($input, 'users'),
                $this->intOption($input, 'tasks'),
                $this->intOption($input, 'audit-logs'),
                $this->intOption($input, 'batch'),
                $progress,
            );
        } catch (InvalidArgumentException | RuntimeException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $output->writeln(sprintf('Created %d users, %d tasks and %d audit entries.', $result->users, $result->tasks, $result->auditEntries));
        $output->writeln(sprintf(
            'Heaviest user id %d, typical user id %d. All bulk accounts use the password %s.',
            $result->heaviestUserId,
            $result->typicalUserId,
            BulkSeeder::PASSWORD,
        ));

        return Command::SUCCESS;
    }

    private function intOption(InputInterface $input, string $name): int
    {
        $value = $input->getOption($name);

        return is_string($value) && ctype_digit($value) ? (int) $value : -1;
    }
}
