<?php declare(strict_types=1);

namespace Modules\Telegram\Command;

use Modules\Telegram\Bot;
use Modules\Telegram\BotApiException;
use Modules\Telegram\Messenger;
use Modules\Telegram\Store;
use Modules\Telegram\Telegram;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The bot: asks Telegram for updates (long polling) until stopped (Ctrl+C), one process per bot.
 * Keeps the chats and messages, answers the commands, and gives Ask its replies.
 */
#[AsCommand(name: 'telegram:bot', description: 'Run the Telegram bot: answers commands and receives the replies for Ask (until Ctrl+C)')]
final class BotCommand extends Command
{
    private bool $stop = false;

    protected function configure(): void
    {
        $this->addOption('once', null, InputOption::VALUE_NONE, 'Ask for updates once and end (to check the token)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $store = Store::default();
        $other = (int) ($store->bot()['pid'] ?? 0);
        if ($other > 0 && $other !== getmypid() && $store->botAlive() && self::running($other)) {
            $io->error("The bot already runs (pid $other): Telegram gives updates to one process only");

            return Command::FAILURE;
        }
        try {
            $messenger = Messenger::default();
            $me = $messenger->api()->getMe();
        } catch (\RuntimeException $e) { // no token, a token Telegram does not know
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        $store->botState(['pid' => getmypid(), 'startedAt' => date(DATE_ATOM), 'at' => time(), 'username' => $me['username'] ?? null, 'error' => null, 'stoppedAt' => null]);
        $io->text(sprintf('Bot @%s runs (pid %d). Allowed chats: %s. Ctrl+C stops it.', $me['username'] ?? '?', getmypid(), implode(', ', Messenger::allowed()) ?: 'none yet: write /start to the bot, then allow the chat'));

        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGINT, fn () => $this->stop = true);
            pcntl_signal(SIGTERM, fn () => $this->stop = true);
        }
        $bot = new Bot($messenger, $store);
        $once = (bool) $input->getOption('once');
        try {
            while (!$this->stop) {
                $offset = (int) ($store->bot()['offset'] ?? 0);
                try {
                    $updates = $messenger->api()->getUpdates($offset, $once ? 0 : 25);
                    $store->botState(['at' => time(), 'error' => null]);
                } catch (BotApiException $e) {
                    $store->botState(['at' => time(), 'error' => $e->getMessage()]);
                    $io->warning($e->getMessage());
                    if ($e->getCode() === 401 || $once) {
                        return Command::FAILURE; // a token Telegram does not know: no use going on
                    }
                    sleep(5);
                    continue;
                }
                foreach ($updates as $update) {
                    try {
                        $bot->handle($update);
                    } catch (\Throwable $e) {
                        $io->warning('update ' . ($update['update_id'] ?? '?') . ': ' . $e->getMessage());
                    }
                    $store->botState(['offset' => (int) $update['update_id'] + 1]);
                    if ($output->isVerbose()) {
                        $io->text(date('H:i:s ') . json_encode($update['message']['text'] ?? $update['callback_query']['data'] ?? '…', JSON_UNESCAPED_UNICODE));
                    }
                }
                try {
                    $bot->remind();
                } catch (\Throwable $e) {
                    $io->warning('remind: ' . $e->getMessage());
                }
                if ($once) {
                    break;
                }
            }
        } finally {
            $store->botState(['stoppedAt' => date(DATE_ATOM)]);
        }
        $io->text('Bot stopped');

        return Command::SUCCESS;
    }

    private static function running(int $pid): bool
    {
        return function_exists('posix_kill') ? posix_kill($pid, 0) : is_dir("/proc/$pid");
    }
}
