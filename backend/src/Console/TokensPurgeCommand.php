<?php

declare(strict_types=1);

namespace App\Console;

use App\Repository\PasswordResetTokenRepository;
use App\Security\RateLimiter;
use App\Security\RefreshTokenService;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Housekeeping for cron or a scheduled task: nothing here is needed for correctness, only to keep the tables small. */
#[AsCommand(name: 'tokens:purge', description: 'Delete expired refresh tokens, used or expired reset tokens and old rate-limit windows')]
final class TokensPurgeCommand extends Command
{
    public function __construct(
        private readonly RefreshTokenService $refreshTokens,
        private readonly PasswordResetTokenRepository $resetTokens,
        private readonly RateLimiter $limiter,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(sprintf('Deleted %d expired refresh tokens.', $this->refreshTokens->purgeExpired()));
        $output->writeln(sprintf(
            'Deleted %d expired or used password reset tokens.',
            $this->resetTokens->purgeExpired($this->clock->now()->modify('-1 day')),
        ));
        $output->writeln(sprintf('Deleted %d old rate-limit windows.', $this->limiter->purge()));

        return Command::SUCCESS;
    }
}
