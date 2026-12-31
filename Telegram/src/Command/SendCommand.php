<?php declare(strict_types=1);

namespace Modules\Telegram\Command;

use Modules\Telegram\Messenger;
use Modules\Telegram\Telegram;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'telegram:send', description: 'Send a message through the Telegram bot (to check the settings)')]
final class SendCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('text', InputArgument::REQUIRED, 'What to write')
            ->addOption('chat', 'c', InputOption::VALUE_REQUIRED, 'The chat id (default: Default chat of the settings)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $chat = Telegram::chat($input->getOption('chat'));
            $sent = Messenger::default()->send($chat, (string) $input->getArgument('text'));
        } catch (\RuntimeException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        $io->success(sprintf('Sent to %s: message %d', $chat, (int) ($sent['message_id'] ?? 0)));

        return Command::SUCCESS;
    }
}
