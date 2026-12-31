<?php declare(strict_types=1);

namespace Modules\Telegram\Action;

use Modules\Telegram\Messenger;
use Modules\Telegram\Store;
use Modules\Telegram\Telegram;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ActionStatus;
use Silent\Core\ModuleAction\AsAction;
use Silent\Core\ModuleAction\ModuleAction;
use Silent\Core\WebDriver\WebDriverInterface;

/**
 * Asks in a chat and waits for the reply: the text written next in the chat (a reply to another
 * question is not taken), or the button pressed. The bot (telegram:bot) has to run: it is the one
 * that receives the reply. Until then the step waits; Stop ends it.
 */
#[AsAction('telegram.ask', label: 'Ask and wait', description: 'Asks in a Telegram chat (buttons if given) and waits for the reply: a code from an SMS, a yes or no', stoppable: true, awaitable: true)]
final class Ask extends ModuleAction
{
    public const RUNNING = 'running';
    public const ANSWERED = 'answered';
    public const FAILED = 'failed';

    public static function paramsClass(): ?string
    {
        return AskParams::class;
    }

    public static function resultClass(): ?string
    {
        return Answer::class;
    }

    public function params(): AskParams
    {
        $params = parent::params();
        \assert($params instanceof AskParams);

        return $params;
    }

    public function run(WebDriverInterface $webdriver, ActionContext $context): mixed
    {
        $params = $this->params();
        $session = $context->sessionId ?? $webdriver->getSession()->sessionId;
        $store = Store::default();
        if (!$store->botAlive()) {
            throw new \RuntimeException('The Telegram bot does not run, so no reply would come: start it with bin/silent telegram:bot');
        }
        $chat = Telegram::chat($params->chat);
        if (!Messenger::isAllowed($chat)) {
            throw new \RuntimeException("The chat $chat is not allowed: the bot does not listen to it (Telegram, Chats: Allow)");
        }
        $after = $store->lastSeq(); // before asking: a reply quicker than this step still counts
        $png = $params->screenshot ? Messenger::screenshot($webdriver) : null;
        $buttons = array_values(array_filter(array_map('trim', $params->buttons), static fn (string $b): bool => $b !== ''));
        $sent = Messenger::default()->send($chat, $params->question, $png, $buttons ?: null, session: $session);
        $timeout = $params->timeout ?? Telegram::settings()->askTimeout;
        $store->updateAsk($session, static fn (): array => [
            'state' => self::RUNNING,
            'chat' => $chat,
            'question' => $params->question,
            'buttons' => $buttons,
            'messageId' => (int) ($sent['message_id'] ?? 0),
            'after' => $after,
            'since' => time(),
            'timeout' => $timeout,
        ]);
        $context->log(sprintf('asked in %s, waiting up to %ds for the reply', $chat, $timeout));

        return ['chat' => $chat, 'messageId' => (int) ($sent['message_id'] ?? 0)];
    }

    public static function status(string $sessionId): ?ActionStatus
    {
        $store = Store::default();
        $ask = $store->ask($sessionId);
        if ($ask === null) {
            return null;
        }
        if (($ask['state'] ?? null) === self::RUNNING) {
            $ask = self::check($store, $sessionId, $ask);
        }
        $since = (int) ($ask['since'] ?? time());
        $at = (int) ($ask['endedAt'] ?? time());
        $info = ['question' => mb_strimwidth((string) ($ask['question'] ?? ''), 0, 80, '…'), 'chat' => (string) ($ask['chat'] ?? '')];

        return match ($ask['state'] ?? null) {
            self::RUNNING => ActionStatus::running($since, $info),
            self::ANSWERED => ActionStatus::finished($since, $at, self::answer($ask), $info),
            default => ActionStatus::failed($since, $at, (string) ($ask['error'] ?? 'failed'), $info),
        };
    }

    public static function stop(string $sessionId, ActionContext $context): mixed
    {
        $ask = Store::default()->updateAsk($sessionId, static fn (array $ask): array => ($ask['state'] ?? null) === self::RUNNING
            ? ['state' => self::FAILED, 'error' => 'Stopped before a reply came', 'endedAt' => time()] + $ask
            : $ask);
        $context->log('stopped waiting for the Telegram reply');

        return ($ask['state'] ?? null) === self::ANSWERED ? self::answer($ask) : null;
    }

    /**
     * Takes the reply from the inbox when it came, ends the wait when its time is up
     *
     * @param array<string, mixed> $ask
     * @return array<string, mixed> the ask now
     */
    private static function check(Store $store, string $sessionId, array $ask): array
    {
        $reply = null;
        foreach ($store->inbox() as $entry) {
            if ((int) $entry['seq'] <= (int) $ask['after'] || (string) $entry['chat'] !== (string) $ask['chat']) {
                continue;
            }
            if (($entry['button'] ?? false) === true) {
                if ((int) ($entry['messageId'] ?? 0) === (int) $ask['messageId']) {
                    $reply = $entry;
                    break;
                }
                continue; // a button of another message
            }
            $text = (string) ($entry['text'] ?? '');
            $replyTo = $entry['replyTo'] ?? null;
            if ($text === '' || str_starts_with($text, '/') || ($replyTo !== null && (int) $replyTo !== (int) $ask['messageId'])) {
                continue; // a command, a picture, a reply to another message
            }
            $reply = $entry;
            break;
        }
        $timedOut = $reply === null && time() - (int) $ask['since'] >= (int) $ask['timeout'];
        if ($reply === null && !$timedOut) {
            return $ask;
        }

        return (array) $store->updateAsk($sessionId, static function (array $now) use ($reply, $ask): array {
            if (($now['state'] ?? null) !== self::RUNNING) {
                return $now; // stopped meanwhile
            }

            return $reply !== null
                ? ['state' => self::ANSWERED, 'answer' => (string) (($reply['button'] ?? false) ? ($reply['label'] ?? $reply['text']) : $reply['text']), 'from' => (string) ($reply['from'] ?? ''), 'button' => (bool) ($reply['button'] ?? false), 'endedAt' => time()] + $now
                : ['state' => self::FAILED, 'error' => sprintf('No reply in %ds', (int) $ask['timeout']), 'endedAt' => time()] + $now;
        });
    }

    /** @param array<string, mixed> $ask */
    private static function answer(array $ask): Answer
    {
        return new Answer((string) ($ask['answer'] ?? ''), (string) ($ask['chat'] ?? ''), (string) ($ask['from'] ?? ''), (bool) ($ask['button'] ?? false));
    }
}
