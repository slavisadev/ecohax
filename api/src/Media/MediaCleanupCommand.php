<?php

namespace App\Media;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:media:cleanup', 'Delete uploads that were never finalized (older than a day)')]
final class MediaCleanupCommand
{
    public function __construct(private readonly MediaService $media)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->writeln(\sprintf('Removed %d abandoned uploads', $this->media->cleanupAbandoned()));

        return Command::SUCCESS;
    }
}
