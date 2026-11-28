<?php

declare(strict_types=1);

namespace App\Console;

use App\Domain\Role;
use App\Exception\EmailTakenException;
use App\Repository\UserRepository;
use App\Security\PasswordHasher;
use App\Validation\Validator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** Creates an account from the command line: how the first administrator of a production system is made. */
#[AsCommand(name: 'user:create', description: 'Create a user account (prints a generated password once when none is given)')]
final class UserCreateCommand extends Command
{
    private const GENERATED_PASSWORD_LENGTH = 20;
    private const PASSWORD_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';

    public function __construct(
        private readonly UserRepository $users,
        private readonly PasswordHasher $hasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'E-mail address (the login)')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Display name')
            ->addOption('role', null, InputOption::VALUE_REQUIRED, 'user or admin', Role::User->value)
            ->addOption('password', null, InputOption::VALUE_REQUIRED, 'Password (10 to 128 characters, a letter and a digit); generated when omitted');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $given = $input->getOption('password');
        $generated = !is_string($given) || $given === '';
        $password = $generated ? $this->generatePassword() : $given;

        // The same rules as the API, so an account made here can always sign in.
        $fields = Validator::forBody([
            'email' => $input->getOption('email'),
            'name' => $input->getOption('name'),
            'role' => $input->getOption('role'),
            'password' => $password,
        ]);
        $email = $fields->email('email');
        $name = $fields->string('name', 1, 100);
        $role = $fields->enum('role', Role::class, required: true);
        $fields->password('password');

        if (!$fields->passes() || !$role instanceof Role) {
            foreach ($fields->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $output->writeln(sprintf('<error>%s: %s</error>', $field, $message));
                }
            }

            return Command::FAILURE;
        }

        try {
            $user = $this->users->create((string) $name, (string) $email, $this->hasher->hash($password), $role);
        } catch (EmailTakenException) {
            $output->writeln('<error>An account with this e-mail already exists.</error>');

            return Command::FAILURE;
        }

        $output->writeln(sprintf('Created %s %s (id %d).', $user->role->value, $user->email, $user->id));
        if ($generated) {
            $output->writeln('Generated password (shown once, store it now): ' . $password);
        }

        return Command::SUCCESS;
    }

    /** Random, with at least one letter and one digit so that it satisfies the password policy. */
    private function generatePassword(): string
    {
        $max = strlen(self::PASSWORD_ALPHABET) - 1;
        do {
            $password = '';
            for ($i = 0; $i < self::GENERATED_PASSWORD_LENGTH; ++$i) {
                $password .= self::PASSWORD_ALPHABET[random_int(0, $max)];
            }
        } while (preg_match('/\d/', $password) !== 1 || preg_match('/[A-Za-z]/', $password) !== 1);

        return $password;
    }
}
