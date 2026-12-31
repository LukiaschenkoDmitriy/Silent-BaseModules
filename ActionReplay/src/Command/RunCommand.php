<?php declare(strict_types=1);

namespace Modules\ActionReplay\Command;

use Modules\ActionReplay\RecordingStore;
use Modules\ActionReplay\Replayer;
use Silent\Console\Session\SessionPicker;
use Modules\ActionReplay\ReplayOptions;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'action-replay:run', description: 'Replay a recording in a session')]
final class RunCommand extends Command
{
    public function __construct(private readonly SessionPicker $sessions)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('recording', InputArgument::OPTIONAL, 'Recording name or .json path (default: pick one)')
            ->addOption('speed', null, InputOption::VALUE_REQUIRED, 'Playback speed, 2 = twice as fast (default: the setting Default speed)')
            ->addOption('no-url', null, InputOption::VALUE_NONE, 'Do not open the URL the recording started on')
            ->addOption('no-resize', null, InputOption::VALUE_NONE, 'Keep the window size (coordinates may then miss)')
            ->addOption('no-force-navigation', null, InputOption::VALUE_NONE, 'Do not open a recorded page that was not reached by the replay')
            ->addOption('navigation-timeout', null, InputOption::VALUE_REQUIRED, 'Seconds to wait for a recorded navigation (default: the setting)')
            ->addOption('all-moves', null, InputOption::VALUE_NONE, 'Send every mouse sample even if the replay gets slower than the recording')
            ->addOption('close', 'c', InputOption::VALUE_NONE, 'Close the session afterwards')
            ->addOption('stop-file', null, InputOption::VALUE_REQUIRED, 'Stop once this file exists (Stop of the action action-replay.play)')
            ->addOption('status-file', null, InputOption::VALUE_REQUIRED, 'Write the state of the replay here as JSON: running (with its progress), then done or failed');
        SessionPicker::configure($this);
        $this->setHelp(<<<'HELP'
              <info>bin/silent action-replay:run login</info>                 pick the session
              <info>bin/silent action-replay:run login --new --close</info>   a clean run
              <info>bin/silent action-replay:run login -s 3f2a --no-url</info> continue on the current page of a session

            From code: <info>ActionReplay::play($webdriver, 'login', ['speed' => 1.5])</info>
            HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $store = RecordingStore::default();
        $status = \Modules\ActionReplay\LiveTask::writer($input->getOption('status-file'));

        try {
            $recording = $store->load($this->recordingName($input, $io, $store));
            $options = new ReplayOptions(
                speed: (float) ($input->getOption('speed') ?? \Modules\ActionReplay\ActionReplay::settings()->defaultSpeed),
                openUrl: !$input->getOption('no-url'),
                resize: !$input->getOption('no-resize'),
                forceNavigation: !$input->getOption('no-force-navigation'),
                navigationTimeout: (float) ($input->getOption('navigation-timeout') ?? \Modules\ActionReplay\ActionReplay::settings()->navigationTimeout),
                allMoves: (bool) $input->getOption('all-moves'),
            );
            $webdriver = $this->sessions->pick($input, $io);
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            $io->error($e->getMessage());
            $status(['state' => 'failed', 'error' => $e->getMessage()]);
            return Command::FAILURE;
        }

        $stopFile = $input->getOption('stop-file');
        $stopped = false;
        if (function_exists('pcntl_signal')) {
            pcntl_async_signals(true);
            foreach ([SIGINT, SIGTERM] as $signal) {
                pcntl_signal($signal, static function () use (&$stopped): void {
                    $stopped = true;
                });
            }
        }
        $shouldStop = static function () use (&$stopped, $stopFile): bool {
            return $stopped || ($stopFile !== null && is_file($stopFile));
        };
        $total = count($recording->events);
        $status(['state' => 'running', 'name' => $recording->name, 'done' => 0, 'total' => $total]);
        $lastWrite = 0.0;

        $io->text(sprintf(
            'Replaying <info>%s</info> (%s) in session <info>%s</info>',
            $recording->name,
            RecordCommand::summary($recording),
            $webdriver->getSession()->sessionId,
        ));

        $bar = $io->createProgressBar(max(1, count($recording->events)));
        try {
            $result = (new Replayer())->play($webdriver, $recording, $options, static function (int $done, int $total) use ($bar, $status, $recording, &$lastWrite): void {
                $bar->setMaxSteps(max(1, $total));
                $bar->setProgress($done);
                if (microtime(true) - $lastWrite >= 0.5) {
                    $lastWrite = microtime(true);
                    $status(['state' => 'running', 'name' => $recording->name, 'done' => $done, 'total' => $total]);
                }
            }, $shouldStop);
            $bar->finish();
            $io->newLine(2);
        } catch (\Throwable $e) {
            $io->newLine(2);
            $io->error(sprintf('%s: %s', $e::class, $e->getMessage()));
            $status(['state' => 'failed', 'name' => $recording->name, 'error' => $e->getMessage()]);
            return Command::FAILURE;
        } finally {
            if ($input->getOption('close')) {
                try {
                    $webdriver->closeSession();
                } catch (\Throwable) {
                    // already gone
                }
            }
        }

        $status(['state' => 'done', 'name' => $recording->name, 'result' => get_object_vars($result)]);
        $want = $recording->viewport();
        $io->definitionList(
            ['Events' => sprintf('%d replayed, %d sent as input%s', $result->events, $result->sent, $result->skipped ? ", {$result->skipped} keys skipped" : '')],
            ['Time' => sprintf('%.2fs, recorded %.2fs', $result->playedMs / 1000, $result->recordedMs / 1000)],
            ['Most behind' => sprintf('%d ms', (int) $result->maxLateMs)],
            ['Mouse samples' => sprintf('%d left out to keep the time (%.1f ms per action in chromedriver)', $result->thinned, $result->tickMs)],
            ['Viewport' => sprintf('%dx%d%s', $result->viewport['width'], $result->viewport['height'],
                $want !== null && ($want['width'] !== $result->viewport['width'] || $want['height'] !== $result->viewport['height'])
                    ? sprintf(' <comment>(recorded %dx%d)</comment>', $want['width'], $want['height']) : '')],
            ['Navigations opened by URL' => $result->forcedNavigations],
        );
        $io->success($result->stopped ? sprintf('Stopped after %d of %d events', $result->played, $result->events) : 'Replayed');

        return Command::SUCCESS;
    }

    private function recordingName(InputInterface $input, SymfonyStyle $io, RecordingStore $store): string
    {
        if ($input->getArgument('recording') !== null) {
            return (string) $input->getArgument('recording');
        }

        $names = array_map(static fn ($r): string => $r->name, $store->all());
        if ($names === []) {
            throw new \RuntimeException('No recordings in ' . $store->dir() . ' (action-replay:record)');
        }
        if (!$input->isInteractive()) {
            throw new \RuntimeException('Pass the recording: ' . implode(', ', $names));
        }

        return (string) $io->choice('Which recording?', $names);
    }
}
