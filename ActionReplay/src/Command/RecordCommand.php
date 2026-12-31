<?php declare(strict_types=1);

namespace Modules\ActionReplay\Command;

use Modules\ActionReplay\ActionReplay;
use Modules\ActionReplay\Recorder;
use Silent\Console\Session\SessionPicker;
use Modules\ActionReplay\Recording;
use Modules\ActionReplay\RecordingStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'action-replay:record', description: 'Record what you do in the browser of a session: mouse, keys, wheel, pauses')]
final class RecordCommand extends Command
{
    public function __construct(private readonly SessionPicker $sessions)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('name', InputArgument::OPTIONAL, 'Recording name (var/action-replay/<name>.json) or a .json path')
            ->addOption('url', 'u', InputOption::VALUE_REQUIRED, 'Open this URL when the recording starts (default: stay on the current page)')
            ->addOption('duration', 'd', InputOption::VALUE_REQUIRED, 'Stop after this many seconds')
            ->addOption('keep', 'k', InputOption::VALUE_NONE, 'Keep a session created for the recording open')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Overwrite an existing recording')
            ->addOption('stop-file', null, InputOption::VALUE_REQUIRED, 'Stop once this file exists (Stop of the action action-replay.record)')
            ->addOption('status-file', null, InputOption::VALUE_REQUIRED, 'Write the state of the recording here as JSON: recording, then saved or failed');
        SessionPicker::configure($this);
        $this->setHelp(<<<'HELP'
            Use the browser window of the session by hand; stop with Enter (or Ctrl+C, or close the tab):

              <info>bin/silent action-replay:record login --url=https://example.com/login</info>
              <info>bin/silent action-replay:record search -s 3f2a</info>        in an open session
              <info>bin/silent action-replay:record demo --new -d 30</info>       30 seconds in a new session

            Recorded: every mouse sample (coalesced pointer events), buttons, wheel, keys, IME and pasted
            text, pauses, top-level navigations, and frames (cross-origin too). Not recorded: browser UI
            (address bar, native select popups, context menus, dialogs) and other tabs.
            HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $store = RecordingStore::default();
        $statusFile = $input->getOption('status-file');
        $status = \Modules\ActionReplay\LiveTask::writer($statusFile);
        $failed = static function (string $error) use ($io, $status): int {
            $io->error($error);
            $status(['state' => 'failed', 'error' => $error]);

            return Command::FAILURE;
        };

        $name = $input->getArgument('name') ?? ($input->isInteractive() ? $io->ask('Recording name', 'recording-' . date('Ymd-His')) : 'recording-' . date('Ymd-His'));
        if (!preg_match('/^[\w.\/-]+$/', (string) $name)) {
            return $failed('Use letters, digits, "-", "_" or "." in the name');
        }
        if ($store->exists($name) && !$input->getOption('force')
            && !($input->isInteractive() && $io->confirm(sprintf('%s exists. Overwrite it?', $store->path($name)), false))) {
            if ($statusFile !== null) {
                return $failed(sprintf('A recording "%s" exists already', $name));
            }
            $io->text('Kept the existing recording (--force to overwrite).');
            return Command::SUCCESS;
        }

        try {
            $webdriver = $this->sessions->pick($input, $io);
        } catch (\RuntimeException $e) {
            return $failed($e->getMessage());
        }

        $stop = $this->stopSignal($input, $input->getOption('stop-file'));
        $status(['state' => 'running', 'name' => basename((string) $name, '.json'), 'session' => $webdriver->getSession()->sessionId]);
        $section = $output instanceof ConsoleOutputInterface ? $output->section() : null;
        $io->text(sprintf(
            'Recording in session <info>%s</info>. Use the browser now; stop with %s.',
            $webdriver->getSession()->sessionId,
            $input->isInteractive() ? '<comment>Enter</comment> (or Ctrl+C)' : 'Ctrl+C or by closing the tab',
        ));

        try {
            $recording = (new Recorder())->record(
                $webdriver,
                basename((string) $name, '.json'),
                $input->getOption('url'),
                $stop,
                static function (Recording $r) use ($section): void {
                    $section?->overwrite(' ' . self::summary($r));
                },
                $input->getOption('duration') !== null ? (float) $input->getOption('duration') : null,
            );
        } catch (\Throwable $e) {
            return $failed($e->getMessage());
        } finally {
            if ($this->sessions->created() && !$input->getOption('keep')) {
                try {
                    $webdriver->closeSession();
                } catch (\Throwable) {
                    // closed with the tab
                }
            }
        }

        $section?->overwrite(' ' . self::summary($recording));
        if (array_intersect_key($recording->stats(), array_flip(['move', 'down', 'wheel', 'keydown', 'text'])) === []) {
            $io->warning('No input was recorded, nothing saved.');
            $status(['state' => 'failed', 'error' => 'No input was recorded, nothing saved']);
            return Command::FAILURE;
        }

        $path = $store->save($recording, (string) $name);
        $stats = $recording->stats();
        $status([
            'state' => 'done',
            'name' => $recording->name,
            'path' => $path,
            'events' => count($recording->events),
            'durationMs' => (int) $recording->duration(),
            'moves' => $stats['move'] ?? 0,
            'clicks' => $stats['down'] ?? 0,
            'keys' => ($stats['keydown'] ?? 0) + ($stats['text'] ?? 0),
            'summary' => self::summary($recording),
        ]);
        foreach ($store->prune(ActionReplay::settings()->keepRecordings, $path) as $deleted) {
            $io->text("Deleted the old recording $deleted (setting Keep recordings)");
        }
        $io->success("Saved $path");
        $io->text(sprintf('Replay it with <info>bin/silent action-replay:run %s</info>', $recording->name));

        return Command::SUCCESS;
    }

    public static function summary(Recording $recording): string
    {
        $stats = $recording->stats();

        return sprintf(
            '%s  moves %d, clicks %d, wheel %d, keys %d, text %d, pages %d',
            gmdate('i:s', (int) ($recording->duration() / 1000)),
            $stats['move'] ?? 0,
            $stats['down'] ?? 0,
            $stats['wheel'] ?? 0,
            $stats['keydown'] ?? 0,
            $stats['text'] ?? 0,
            count(array_filter($recording->events, static fn (array $e): bool => $e['type'] === 'navigate' && empty($e['sameDocument']))),
        );
    }

    /** @return \Closure(): bool true once Enter was pressed, Ctrl+C (or SIGTERM) sent or the stop file made */
    private function stopSignal(InputInterface $input, ?string $stopFile = null): \Closure
    {
        $stopped = false;
        if (function_exists('pcntl_signal')) {
            pcntl_async_signals(true);
            foreach ([SIGINT, SIGTERM] as $signal) {
                pcntl_signal($signal, static function () use (&$stopped): void {
                    $stopped = true;
                });
            }
        }

        $stdin = $input->isInteractive() ? STDIN : null;
        if ($stdin !== null) {
            stream_set_blocking($stdin, false);
        }

        return static function () use (&$stopped, $stdin, $stopFile): bool {
            if ($stdin !== null && fgets($stdin) !== false) {
                $stopped = true;
            }
            if ($stopFile !== null && is_file($stopFile)) {
                $stopped = true;
            }

            return $stopped;
        };
    }
}
