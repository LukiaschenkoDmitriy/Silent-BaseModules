<?php declare(strict_types=1);

namespace Modules\IsolatedDisplay\Command;

use Modules\IsolatedDisplay\Display;
use Modules\IsolatedDisplay\Displays;
use Modules\IsolatedDisplay\IsolatedDisplay;
use Modules\IsolatedDisplay\NeedsInstallException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'display', description: 'The X displays of the IsolatedDisplay module: those of the sessions, or a shared one to start and stop')]
final class DisplayCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::OPTIONAL, 'list, start, stop or status', 'list')
            ->addOption('display', 'd', InputOption::VALUE_REQUIRED, 'The shared display (default: SILENT_ISOLATED_DISPLAY when it is :N, else :2)')
            ->addOption('backend', null, InputOption::VALUE_REQUIRED, implode(', ', Display::BACKENDS), 'xorg')
            ->addOption('size', null, InputOption::VALUE_REQUIRED, 'Screen size, e.g. 1920x1080 (default: the size of the desktop)')
            ->addOption('monitor', 'm', InputOption::VALUE_NONE, 'xorg: a hidden monitor with the EDID of the real panel, for its refresh rate (else 60 Hz). Untested')
            ->addOption('edid', null, InputOption::VALUE_REQUIRED, 'xorg: like --monitor, with this EDID file')
            ->setHelp(<<<'HELP'
                Every new session gets a display of its own (IsolatedDisplay in Setup::modules()), from :10 up,
                that ends with its browser:
                  <info>bin/silent display</info>                         the displays of the sessions

                A display shared by every session (SILENT_ISOLATED_DISPLAY=:2), started by hand:
                  <info>bin/silent display start</info>                   Xorg on the NVIDIA GPU, hidden (real WebGL)
                  <info>bin/silent display start --monitor</info>         the same, at the refresh rate of the panel (165 Hz)
                  <info>bin/silent display start --backend=xephyr</info>  a window showing the display, to try things
                  <info>bin/silent display status</info>
                  <info>bin/silent display stop</info>

                The xorg backend needs its config in /etc/X11 once (the command prints the sudo line).
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $display = new Display((string) ($input->getOption('display') ?? IsolatedDisplay::sharedDisplay()));

        try {
            return match ((string) $input->getArgument('action')) {
                'start' => $this->start($io, $display, (string) $input->getOption('backend'), $input->getOption('size'), $this->edid($input)),
                'stop' => $this->stop($io, $display),
                'status' => $this->status($io, $display),
                'list' => $this->list($io),
                default => throw new \InvalidArgumentException('Action is list, start, stop or status'),
            };
        } catch (NeedsInstallException $e) {
            $io->warning($e->getMessage());
            $output->writeln('  ' . $e->command);
            $output->writeln('');
            return Command::FAILURE;
        } catch (\Throwable $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }
    }

    private function edid(InputInterface $input): ?string
    {
        if (($path = $input->getOption('edid')) !== null) {
            if (Display::edidMode((string) $path) === null) {
                throw new \InvalidArgumentException("$path is not an EDID");
            }
            return (string) realpath((string) $path);
        }

        return $input->getOption('monitor') ? Display::panelEdid() : null;
    }

    private function start(SymfonyStyle $io, Display $display, string $backend, ?string $size, ?string $edid): int
    {
        $parsed = null;
        if ($size !== null) {
            if (!preg_match('/^(\d+)x(\d+)$/', $size, $m)) {
                throw new \InvalidArgumentException('--size is WIDTHxHEIGHT, e.g. 1920x1080');
            }
            $parsed = [(int) $m[1], (int) $m[2]];
        }

        if ($edid !== null && ($mode = Display::edidMode($edid)) !== null) {
            $io->text(sprintf('Monitor: %dx%d at %.2f Hz (%s)', $mode[0], $mode[1], $mode[2], $edid));
            $parsed ??= [$mode[0], $mode[1]];
        }
        $io->success($display->start($backend, $parsed, 15.0, $edid));
        if ($backend !== 'xorg') {
            $io->note('No GPU on this backend: WebGL and canvas differ from the real browser.');
        }

        return $this->status($io, $display);
    }

    private function stop(SymfonyStyle $io, Display $display): int
    {
        if (!$display->isRunning()) {
            $io->text("Nothing runs on {$display->display}.");
            return Command::SUCCESS;
        }
        if (!$display->stop()) {
            $io->error("Could not stop the X server of {$display->display} (not one of xorg, xvfb, xephyr?)");
            return Command::FAILURE;
        }
        $io->success("Stopped {$display->display}");

        return Command::SUCCESS;
    }

    private function status(SymfonyStyle $io, Display $display): int
    {
        if (!$display->isRunning()) {
            $io->text(sprintf('<comment>%s is not running</comment>: bin/silent display start -d %s', $display->display, $display->display));
            return Command::SUCCESS;
        }

        $area = $display->workarea();
        $io->definitionList(
            ['Display' => $display->display],
            ['Server' => sprintf('%s, pid %s', $display->backend() ?? 'unknown', $display->pid() ?? '?')],
            ['Work area' => vsprintf('%dx%d at %d,%d', [$area[2], $area[3], $area[0], $area[1]])],
            ['Sessions' => IsolatedDisplay::mode() === $display->display
                ? 'new sessions open here (' . IsolatedDisplay::ENV . '=' . $display->display . ')'
                : 'new sessions get displays of their own: ' . IsolatedDisplay::ENV . '=' . $display->display . ' sends them here'],
        );

        return Command::SUCCESS;
    }

    private function list(SymfonyStyle $io): int
    {
        $mode = IsolatedDisplay::mode();
        $io->text(match (true) {
            $mode === null => sprintf('<comment>Off</comment> (%s=0): sessions open on the desktop', IsolatedDisplay::ENV),
            $mode === IsolatedDisplay::SESSION => sprintf('Each new session gets a display of its own, from :%d', Displays::FIRST),
            default => "New sessions open on the shared display $mode",
        });

        $rows = [];
        foreach ((new Displays())->all() as $display => $record) {
            $rows[] = [
                $display,
                $record['session'] ?? '<comment>being created</comment>',
                sprintf('%s, pid %s', $record['backend'], (new Display($display))->pid() ?? '?'),
                date('Y-m-d H:i:s', $record['started']),
            ];
        }
        $io->newLine();
        if ($rows === []) {
            $io->text('No session has a display of its own now.');
        } else {
            $io->table(['Display', 'Session', 'Server', 'Started'], $rows);
        }

        return Command::SUCCESS;
    }
}
