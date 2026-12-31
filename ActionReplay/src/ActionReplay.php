<?php declare(strict_types=1);

namespace Modules\ActionReplay;

use Silent\Core\Module\Module;
use Silent\Core\WebDriver\WebDriverInterface;

/**
 * Records input (mouse with every sample, keys, wheel, pauses) in a browser and replays it.
 * Installed, never turned on: it does nothing when a session starts. Used through its actions in
 * an open session (the CRM, bin/silent action:run) and its commands:
 *
 *   action-replay.record (stoppable)   record in the background, until Stop
 *   action-replay.play                                       replay a recording
 *
 * Record:  bin/silent action-replay:record login --url=https://example.com
 * Replay:  bin/silent action-replay:run login
 *
 * From code:
 *   ActionReplay::play($webdriver, 'login');
 *   ActionReplay::play($webdriver, 'login', ['speed' => 1.5, 'openUrl' => false]);
 *
 * In a session already open: the action action-replay.play (bin/silent action:run, the CRM).
 *
 * Settings (module:settings ActionReplay): ActionReplaySettings. Recordings: the collection
 * action-replay.recordings (collection:items, collection:run).
 *
 * Options: see ReplayOptions (speed, openUrl, resize, forceNavigation, navigationTimeout, batchSize).
 */
#[\Modules\Crm\Integration(Crm\ActionReplayForCrm::class)]
class ActionReplay extends Module
{
    public static function getDescription(): string
    {
        return 'Records mouse, keyboard, wheel and pauses in the browser and replays them (action-replay:record, action-replay:run)';
    }

    /** @param ReplayOptions|array<string, mixed> $options */
    public static function play(WebDriverInterface $webdriver, string|Recording $recording, ReplayOptions|array $options = []): ReplayResult
    {
        $recording = is_string($recording) ? RecordingStore::default()->load($recording) : $recording;
        $options = is_array($options) ? ReplayOptions::fromArray($options) : $options;

        return (new Replayer())->play($webdriver, $recording, $options);
    }

    public static function settingsClass(): ?string
    {
        return ActionReplaySettings::class;
    }

    public static function settings(): ActionReplaySettings
    {
        $settings = parent::settings();
        \assert($settings instanceof ActionReplaySettings);

        return $settings;
    }

    /** The recordings, for clients to list, rename, delete and replay */
    public static function collections(): array
    {
        return [Recordings::class];
    }

    /** In an open session, when a client asks: a step of a scenario of the CRM, action:run */
    public static function actions(): array
    {
        return [Action\PlayRecording::class, Action\Record::class];
    }
}
