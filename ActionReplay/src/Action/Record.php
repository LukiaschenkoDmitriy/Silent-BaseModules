<?php declare(strict_types=1);

namespace Modules\ActionReplay\Action;

use Modules\ActionReplay\ActionReplay;
use Modules\ActionReplay\LiveTask;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ActionStatus;
use Silent\Core\ModuleAction\AsAction;
use Silent\Core\ModuleAction\ModuleAction;
use Silent\Core\WebDriver\WebDriverInterface;

/**
 * Records in the background of the session until stopped (a Stop in the CRM, bin/silent action:stop
 * action-replay.record) or the max time; the recording is then saved for action-replay.play.
 */
#[AsAction('action-replay.record', label: 'Record', description: 'Records mouse, keyboard, wheel and pauses in the session in the background, until Stop (or the max time)', stoppable: true)]
final class Record extends ModuleAction
{
    public static function paramsClass(): ?string
    {
        return RecordParams::class;
    }

    public static function resultClass(): ?string
    {
        return RecordingStarted::class;
    }

    public function params(): RecordParams
    {
        $params = parent::params();
        \assert($params instanceof RecordParams);

        return $params;
    }

    public function run(WebDriverInterface $webdriver, ActionContext $context): mixed
    {
        $params = $this->params();
        $session = $context->sessionId ?? $webdriver->getSession()->sessionId;

        $command = ['action-replay:record', $params->name];
        if ($params->overwrite) {
            $command[] = '--force';
        }
        if ($params->url !== null && $params->url !== '') {
            $command[] = '--url=' . $params->url;
        }
        $maxSeconds = $params->maxSeconds ?? ActionReplay::settings()->maxRecordingSeconds;
        if ($maxSeconds !== null && $maxSeconds > 0) {
            $command[] = '--duration=' . $maxSeconds;
        }
        self::task($session)->start($command);
        $context->log(sprintf('recording "%s"%s: stop it with Stop', $params->name, $maxSeconds ? " for at most {$maxSeconds}s" : ''));

        return new RecordingStarted($params->name, $session);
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
        $info = ['name' => (string) ($status['name'] ?? '')];

        return match (true) {
            $task->running() => ActionStatus::running($since, $info),
            $task->lost() => ActionStatus::failed($since, $at, 'The recording ended without saving', $info),
            ($status['state'] ?? null) === LiveTask::DONE => ActionStatus::finished($since, $at, self::saved($status), $info),
            default => ActionStatus::failed($since, $at, (string) ($status['error'] ?? 'failed'), $info),
        };
    }

    public static function stop(string $sessionId, ActionContext $context): mixed
    {
        $status = self::task($sessionId)->stop();
        if (($status['state'] ?? null) !== LiveTask::DONE) {
            throw new \RuntimeException('Not saved: ' . ($status['error'] ?? 'unknown error'));
        }
        $context->log((string) ($status['summary'] ?? ''));

        return self::saved($status);
    }

    public static function task(string $sessionId): LiveTask
    {
        return new LiveTask('record', $sessionId);
    }

    /** @param array<string, mixed> $status */
    private static function saved(array $status): RecordingSaved
    {
        return new RecordingSaved(
            (string) $status['name'],
            (string) $status['path'],
            (int) $status['events'],
            (int) $status['durationMs'],
            (int) ($status['moves'] ?? 0),
            (int) ($status['clicks'] ?? 0),
            (int) ($status['keys'] ?? 0),
        );
    }
}
