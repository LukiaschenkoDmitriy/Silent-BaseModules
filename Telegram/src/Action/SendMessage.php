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
 * Writes to a chat through the bot, with a picture if asked, and buttons: links, save, delete, a
 * scenario to run when pressed, press buttons the step waits for (Wait for a press).
 *
 * Awaitable: with Wait for a press its end is the press (status), else it ends as it is sent.
 */
#[AsAction('telegram.send', label: 'Send a message', description: 'Writes to a Telegram chat through the bot: a picture, buttons (links, a scenario to run), and waits for a press if asked', stoppable: true, awaitable: true)]
final class SendMessage extends ModuleAction
{
    public const RUNNING = 'running';
    public const SENT = 'sent';
    public const FAILED = 'failed';

    public static function paramsClass(): ?string
    {
        return SendParams::class;
    }

    public static function resultClass(): ?string
    {
        return MessageSent::class;
    }

    public function params(): SendParams
    {
        $params = parent::params();
        \assert($params instanceof SendParams);

        return $params;
    }

    public function run(WebDriverInterface $webdriver, ActionContext $context): mixed
    {
        $params = $this->params();
        $session = $context->sessionId ?? $webdriver->getSession()->sessionId;
        $store = Store::default();
        $chat = Telegram::chat($params->chat);
        if ($params->wait) {
            if (!$store->botAlive()) {
                throw new \RuntimeException('The Telegram bot does not run, so no press would come: start it with bin/silent telegram:bot');
            }
            if (!Messenger::isAllowed($chat)) {
                throw new \RuntimeException("The chat $chat is not allowed: the bot does not listen to it (Telegram, Chats: Allow)");
            }
        }
        $store->updateAsk(self::key($session), static fn (): ?array => null); // a send before this one is over
        $image = trim((string) $params->imageUrl);
        $photo = $image !== '' ? $image : ($params->screenshot ? Messenger::screenshot($webdriver) : null);

        $hooks = [];
        $markup = $params->markup(static function (ButtonParams $card) use ($store, $session, &$hooks): string {
            return $hooks[] = $store->addHook([
                'scenario' => trim((string) $card->scenario),
                'label' => trim($card->label),
                'data' => $card->payload(),
                'session' => $session,
                'runIn' => $card->runIn->value,
                'setup' => trim((string) $card->setup) !== '' ? trim((string) $card->setup) : null,
                'closeAfter' => $card->closeAfter,
                'once' => $card->once,
            ]);
        });
        $after = $store->lastSeq(); // before sending: a press quicker than this step still counts
        try {
            $sent = Messenger::default()->send($chat, $params->text, $photo, silent: $params->silent, session: $session, format: $params->format, markup: $markup);
        } catch (\Throwable $e) {
            $store->forgetHooks($hooks);

            throw $e;
        }
        $messageId = (int) ($sent['message_id'] ?? 0);
        $store->attachHooks($hooks, $chat, $messageId);
        if (isset($sent['photoFailed'])) {
            $context->log("the picture was left out: {$sent['photoFailed']}");
        }
        $png = !isset($sent['photoFailed']) && $photo !== null;
        $context->log(sprintf('sent to %s%s: message %d%s', $chat, $png ? ' with a picture' : '', $messageId, $hooks !== [] ? sprintf(', %d scenario button%s', count($hooks), count($hooks) === 1 ? '' : 's') : ''));

        $timeout = $params->timeout ?? Telegram::settings()->askTimeout;
        $store->updateAsk(self::key($session), static fn (): array => [
            'state' => $params->wait ? self::RUNNING : self::SENT,
            'chat' => $chat,
            'messageId' => $messageId,
            'text' => $params->text,
            'photo' => $png,
            'after' => $after,
            'since' => time(),
            'timeout' => $timeout,
        ] + ($params->wait ? [] : ['endedAt' => time()]));
        if ($params->wait) {
            $context->log(sprintf('waiting up to %ds for a press', $timeout));
        }

        return new MessageSent($chat, $messageId, $params->text, $png);
    }

    public static function status(string $sessionId): ?ActionStatus
    {
        $store = Store::default();
        $sent = $store->ask(self::key($sessionId));
        if ($sent === null) {
            return null;
        }
        if (($sent['state'] ?? null) === self::RUNNING) {
            $sent = self::check($store, $sessionId, $sent);
        }
        $since = (int) ($sent['since'] ?? time());
        $at = (int) ($sent['endedAt'] ?? time());
        $info = ['chat' => (string) ($sent['chat'] ?? ''), 'messageId' => (int) ($sent['messageId'] ?? 0)];

        return match ($sent['state'] ?? null) {
            self::RUNNING => ActionStatus::running($since, $info),
            self::SENT => ActionStatus::finished($since, $at, self::result($sent), $info),
            default => ActionStatus::failed($since, $at, (string) ($sent['error'] ?? 'failed'), $info),
        };
    }

    public static function stop(string $sessionId, ActionContext $context): mixed
    {
        $sent = Store::default()->updateAsk(self::key($sessionId), static fn (array $sent): ?array => $sent === [] ? null : (($sent['state'] ?? null) === self::RUNNING
            ? ['state' => self::FAILED, 'error' => 'Stopped before a press came', 'endedAt' => time()] + $sent
            : $sent));
        $context->log('stopped waiting for a press');

        return ($sent['state'] ?? null) === self::SENT ? self::result($sent) : null;
    }

    /** The file of the last send of a session, next to those of Ask */
    private static function key(string $sessionId): string
    {
        return $sessionId . '.send';
    }

    /**
     * Takes the press from the inbox when it came, ends the wait when its time is up
     *
     * @param array<string, mixed> $sent
     * @return array<string, mixed>
     */
    private static function check(Store $store, string $sessionId, array $sent): array
    {
        $press = null;
        foreach ($store->inbox() as $entry) {
            if ((int) $entry['seq'] > (int) $sent['after'] && ($entry['button'] ?? false) === true
                && (string) $entry['chat'] === (string) $sent['chat'] && (int) ($entry['messageId'] ?? 0) === (int) $sent['messageId']) {
                $press = $entry;
                break;
            }
        }
        $timedOut = $press === null && time() - (int) $sent['since'] >= (int) $sent['timeout'];
        if ($press === null && !$timedOut) {
            return $sent;
        }

        return (array) $store->updateAsk(self::key($sessionId), static function (array $now) use ($press, $sent): array {
            if (($now['state'] ?? null) !== self::RUNNING) {
                return $now; // stopped meanwhile
            }

            return $press !== null
                ? ['state' => self::SENT, 'pressed' => (string) ($press['label'] ?? $press['text']), 'pressedBy' => (string) ($press['from'] ?? ''), 'endedAt' => time()] + $now
                : ['state' => self::FAILED, 'error' => sprintf('No press in %ds', (int) $sent['timeout']), 'endedAt' => time()] + $now;
        });
    }

    /** @param array<string, mixed> $sent */
    private static function result(array $sent): MessageSent
    {
        return new MessageSent((string) $sent['chat'], (int) $sent['messageId'], (string) ($sent['text'] ?? ''), (bool) ($sent['photo'] ?? false), $sent['pressed'] ?? null, $sent['pressedBy'] ?? null);
    }
}
