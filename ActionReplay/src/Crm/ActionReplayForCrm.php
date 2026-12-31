<?php declare(strict_types=1);

namespace Modules\ActionReplay\Crm;

use Modules\Crm\Adapter;
use Modules\Crm\Ui;
use Silent\Core\ModuleAction\ActionStatus;

/**
 * ActionReplay in the CRM (the module Crm reads it from Integration on the class ActionReplay):
 * recording and replay on the session page, icons of the recordings
 */
final class ActionReplayForCrm extends Adapter
{
    public function ui(): array
    {
        return [
            'action-replay.record' => Ui::make()
                ->frame(Ui::VIEWER, tone: 'danger', pulse: true)
                ->badge(Ui::VIEWER, 'REC {timer} · {info.name}', tone: 'danger', icon: 'record')
                ->button(Ui::VIEWER, 'Stop', tone: 'danger', icon: 'stop')
                ->badge(Ui::LIST, 'REC {timer}', tone: 'danger', icon: 'record')
                ->notice(Ui::VIEWER, 'Saved {result.name}: {result.events} events, {result.durationMs} ms', tone: 'success', when: ActionStatus::FINISHED, for: 8, icon: 'check')
                ->notice(Ui::VIEWER, 'Recording {info.name} failed: {error}', tone: 'danger', when: ActionStatus::FAILED, for: 15, icon: 'warning'),
            'action-replay.play' => Ui::make()
                ->frame(Ui::VIEWER, tone: 'primary', pulse: true)
                ->badge(Ui::VIEWER, 'Replay {timer} · {info.name}', tone: 'primary', icon: 'play')
                ->progress(Ui::VIEWER, '{info.done}', '{info.total}', tone: 'primary')
                ->button(Ui::VIEWER, 'Stop replay', tone: 'danger', icon: 'stop')
                ->lock('control', 'A replay runs: your mouse and keys would mix with it')
                ->badge(Ui::LIST, 'REPLAY {timer}', tone: 'primary', icon: 'play')
                ->notice(Ui::VIEWER, 'Replay of {info.name} ended: {result.played} of {result.events} events', tone: 'success', when: ActionStatus::FINISHED, for: 8, icon: 'check')
                ->notice(Ui::VIEWER, 'Replay of {info.name} failed: {error}', tone: 'danger', when: ActionStatus::FAILED, for: 15, icon: 'warning'),
        ];
    }

    public function icons(): array
    {
        return ['action-replay.recordings' => ['rename' => 'pencil', 'duplicate' => 'copy', 'delete' => 'trash', 'replay' => 'play']];
    }
}
