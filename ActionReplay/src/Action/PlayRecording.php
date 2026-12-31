<?php declare(strict_types=1);

namespace Modules\ActionReplay\Action;

use Modules\ActionReplay\LiveTask;
use Modules\ActionReplay\RecordingStore;
use Modules\ActionReplay\ReplayResult;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ActionStatus;
use Silent\Core\ModuleAction\AsAction;
use Silent\Core\ModuleAction\ModuleAction;
use Silent\Core\WebDriver\WebDriverInterface;

/**
 * Plays a recording in the background of the session (bin/silent action-replay:run in its own
 * process): it ends by itself, or with Stop. A scenario waits for its end; its result is then the
 * ReplayResult.
 */
#[AsAction('action-replay.play', label: 'Replay a recording', description: 'Plays a recording of mouse, keyboard, wheel and pauses in the session, with its timing; Stop ends it', awaitable: true)]
final class PlayRecording extends ModuleAction
{
    public static function paramsClass(): ?string
    {
        return PlayRecordingParams::class;
    }

    public static function resultClass(): ?string
    {
        return ReplayResult::class;
    }

    public function params(): PlayRecordingParams
    {
        $params = parent::params();
        \assert($params instanceof PlayRecordingParams);

        return $params;
    }

    public function run(WebDriverInterface $webdriver, ActionContext $context): mixed
    {
        return self::start($context->sessionId ?? $webdriver->getSession()->sessionId, $this->params(), $context);
    }

    /**
     * Starts playing in the background of a session (run(), the Recordings collection)
     *
     * @return array{recording: string, session: string, started: true}
     */
    public static function start(string $session, PlayRecordingParams $params, ActionContext $context): array
    {
        $store = RecordingStore::default();
        if (!$store->exists($params->recording)) {
            throw new \InvalidArgumentException(sprintf('No recording "%s" in %s', $params->recording, $store->dir()));
        }
        $task = self::task($session);
        if ($task->running()) {
            throw new \RuntimeException(sprintf('A replay already runs in session %s: stop it first', $session));
        }
        $options = $params->options();

        $command = ['action-replay:run', $params->recording, '--speed=' . $options->speed, '--navigation-timeout=' . $options->navigationTimeout];
        foreach (['no-url' => !$params->openUrl, 'no-resize' => !$params->resize, 'no-force-navigation' => !$params->forceNavigation, 'all-moves' => $params->allMoves] as $flag => $on) {
            if ($on) {
                $command[] = '--' . $flag;
            }
        }
        $task->start($command);
        $context->log("playing {$params->recording} at x{$options->speed}");

        return ['recording' => $params->recording, 'session' => $session, 'started' => true];
    }

    public static function status(string $sessionId): ?ActionStatus
    {
        $task = self::task($sessionId);
        $status = $task->status();
        if ($status === null) {
            return null;
        }
        $since = (int) ($status['since'] ?? $status['at'] ?? time());
        $at = (int) ($status['at'] ?? time());
        $info = ['name' => (string) ($status['name'] ?? ''), 'done' => (int) ($status['done'] ?? 0), 'total' => (int) ($status['total'] ?? 0)];

        return match (true) {
            $task->running() => ActionStatus::running($since, $info),
            $task->lost() => ActionStatus::failed($since, $at, 'The replay ended without a word', $info),
            ($status['state'] ?? null) === LiveTask::DONE => ActionStatus::finished($since, $at, $status['result'] ?? null, $info),
            default => ActionStatus::failed($since, $at, (string) ($status['error'] ?? 'failed'), $info),
        };
    }

    public static function stop(string $sessionId, ActionContext $context): mixed
    {
        $status = self::task($sessionId)->stop();
        if (($status['state'] ?? null) !== LiveTask::DONE) {
            throw new \RuntimeException('The replay failed: ' . ($status['error'] ?? 'unknown error'));
        }
        $result = (array) ($status['result'] ?? []);
        $context->log(sprintf('stopped after %d of %d events', $result['played'] ?? 0, $result['events'] ?? 0));

        return $result;
    }

    public static function task(string $sessionId): LiveTask
    {
        return new LiveTask('replay', $sessionId);
    }
}
