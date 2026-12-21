<?php

namespace App\Guest;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:guests:purge', 'Remove the accounts of the guest preview and everything they created')]
final class PurgeGuestsCommand
{
    public function __construct(private readonly GuestService $guests)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Only guests created more than this many days ago')] ?int $olderThanDays = null,
    ): int {
        $io->writeln(\sprintf('Removed %d guest accounts', $this->guests->purge($olderThanDays)));

        return Command::SUCCESS;
    }
}
