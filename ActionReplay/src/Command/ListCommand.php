<?php declare(strict_types=1);

namespace Modules\ActionReplay\Command;

use Modules\ActionReplay\RecordingStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'action-replay:list', description: 'List the recordings')]
final class ListCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $store = RecordingStore::default();
        $recordings = $store->all();

        if ($recordings === []) {
            $io->text('No recordings in ' . $store->dir() . ' (action-replay:record)');
            return Command::SUCCESS;
        }

        $rows = [];
        foreach ($recordings as $recording) {
            $viewport = $recording->viewport();
            $rows[] = [
                $recording->name,
                substr((string) ($recording->meta['recordedAt'] ?? ''), 0, 16),
                RecordCommand::summary($recording),
                $viewport !== null ? "{$viewport['width']}x{$viewport['height']}" : '?',
                $recording->url() ?? '',
            ];
        }

        $io->table(['Name', 'Recorded', 'Content', 'Viewport', 'Start URL'], $rows);

        return Command::SUCCESS;
    }
}
