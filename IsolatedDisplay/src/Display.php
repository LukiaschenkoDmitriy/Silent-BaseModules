<?php declare(strict_types=1);

namespace Modules\IsolatedDisplay;

/**
 * An X display nobody looks at, for the browsers of the host nodes (Chrome --display=:N): one a
 * session gets for itself (startForSession: it ends with the browser), or one shared by every
 * session (start: it runs until stopped).
 *
 *   xorg    a second Xorg on the NVIDIA GPU without a monitor: real GPU, same WebGL as the desktop.
 *           Runs as the user (a seat of its own, no VT); Xorg reads the config of a non-root server
 *           only from /etc/X11, so it is installed there once with sudo (start() says how).
 *   xvfb    software rendering (no GPU): WebGL differs from the real browser
 *   xephyr  for trying things: a window on the desktop that shows the display, software rendering
 *
 * The screen gets the size and the work area of the desktop (the GNOME top bar), so screen.* in the
 * hidden browser match the real one.
 */
final class Display
{
    public const BACKENDS = ['xorg', 'xvfb', 'xephyr'];
    public const XORG_CONFIG = 'silent-hidden-display.conf';
    /** The output of the GPU the xorg backend puts a monitor on (DFP-0: HDMI of a laptop, nothing plugged in) */
    public const XORG_OUTPUT = 'DFP-0';

    /**
     * Copies the EDID of the built-in panel (or the first connected monitor) to var/isolated-display, for a
     * hidden monitor with the refresh rate of the real one.
     */
    public static function panelEdid(): string
    {
        $found = null;
        foreach ([...glob('/sys/class/drm/card*-eDP-*') ?: [], ...glob('/sys/class/drm/card*-*') ?: []] as $connector) {
            if (trim((string) @file_get_contents("$connector/status")) === 'connected' && strlen($edid = (string) @file_get_contents("$connector/edid")) >= 128) {
                $found = $edid;
                break;
            }
        }
        if ($found === null) {
            throw new \RuntimeException('No connected monitor with an EDID in /sys/class/drm');
        }

        $path = IsolatedDisplay::sharedDir(null, true) . '/monitor-edid.bin';
        if (!is_file($path) || file_get_contents($path) !== $found) {
            file_put_contents($path, $found);
        }

        return $path;
    }

    /** @return array{0: int, 1: int, 2: float}|null width, height and refresh rate of the preferred mode of an EDID */
    public static function edidMode(string $path): ?array
    {
        $edid = (string) @file_get_contents($path);
        $d = substr($edid, 54, 18);
        if (strlen($d) < 18 || ($clock = unpack('v', $d)[1] * 10_000) === 0) {
            return null;
        }
        $b = array_values(unpack('C*', $d));
        $width = $b[2] | (($b[4] & 0xF0) << 4);
        $hBlank = $b[3] | (($b[4] & 0x0F) << 8);
        $height = $b[5] | (($b[7] & 0xF0) << 4);
        $vBlank = $b[6] | (($b[7] & 0x0F) << 8);

        return [$width, $height, round($clock / (($width + $hBlank) * ($height + $vBlank)), 2)];
    }

    public function __construct(
        public readonly string $display = ':2',
        private readonly ?string $hostDisplay = null,
    ) {
        if (!preg_match('/^:\d+$/', $display)) {
            throw new \InvalidArgumentException("Display must look like :2, got $display");
        }
    }

    public function number(): int
    {
        return (int) substr($this->display, 1);
    }

    /**
     * Whether the X server of the display runs: from its lock file and socket, without connecting
     * (a display of a session ends when its last client leaves, a probe would be one)
     */
    public function isRunning(): bool
    {
        return $this->pid() !== null && file_exists($this->socket());
    }

    public function socket(): string
    {
        return sprintf('/tmp/.X11-unix/X%d', $this->number());
    }

    /** Pid of the X server of the display (from its lock file) */
    public function pid(): ?int
    {
        $lock = sprintf('/tmp/.X%d-lock', $this->number());
        $pid = is_file($lock) ? (int) trim((string) file_get_contents($lock)) : 0;

        return $pid > 0 && self::alive($pid) ? $pid : null;
    }

    /** xorg, xvfb or xephyr: what runs the display, from the command line of its server */
    public function backend(): ?string
    {
        $pid = $this->pid();
        $cmdline = $pid !== null ? (string) @file_get_contents("/proc/$pid/cmdline") : '';

        return match (true) {
            str_contains($cmdline, 'Xephyr') => 'xephyr',
            str_contains($cmdline, 'Xvfb') => 'xvfb',
            str_contains($cmdline, 'Xorg') => 'xorg',
            default => null,
        };
    }

    /**
     * Size and work area of the desktop the display copies: those of its primary monitor.
     *
     * @return array{size: array{0: int, 1: int}, workarea: array{0: int, 1: int, 2: int, 3: int}}
     */
    public function hostGeometry(): array
    {
        $hostDisplay = $this->hostDisplay ?? (getenv('DISPLAY') ?: ':0');
        $host = new X11($hostDisplay);
        $size = $host->screenSize();
        $workarea = $host->workarea() ?? [0, 0, $size[0], $size[1]];

        // several monitors: the screen spans them all (two 1080p one above the other: 1920x2160), the
        // browser takes the primary one, as a maximized window on the desktop does
        $monitor = self::primaryMonitor($hostDisplay);
        if ($monitor === null) {
            return ['size' => $size, 'workarea' => $workarea];
        }
        [$mx, $my, $mw, $mh] = $monitor;
        $left = max($workarea[0], $mx);
        $top = max($workarea[1], $my);
        $right = min($workarea[0] + $workarea[2], $mx + $mw);
        $bottom = min($workarea[1] + $workarea[3], $my + $mh);
        $area = $right > $left && $bottom > $top ? [$left - $mx, $top - $my, $right - $left, $bottom - $top] : [0, 0, $mw, $mh];

        return ['size' => [$mw, $mh], 'workarea' => $area];
    }

    /**
     * x, y, width and height of the primary monitor of a display (the first connected one without a
     * primary), from xrandr; null when xrandr says nothing of it
     *
     * @return array{0: int, 1: int, 2: int, 3: int}|null
     */
    public static function primaryMonitor(string $display): ?array
    {
        $query = (string) shell_exec(sprintf('xrandr -d %s --query 2>/dev/null', escapeshellarg($display)));
        $first = null;
        foreach (explode("\n", $query) as $line) {
            if (!preg_match('/^\S+ connected (primary )?(\d+)x(\d+)\+(\d+)\+(\d+)/', $line, $m)) {
                continue;
            }
            $monitor = [(int) $m[4], (int) $m[5], (int) $m[2], (int) $m[3]];
            if ($m[1] !== '') {
                return $monitor;
            }
            $first ??= $monitor;
        }

        return $first;
    }

    /**
     * Starts the X server in the background and gives it the work area of the desktop.
     *
     * @param array{0: int, 1: int}|null $size screen size (default: the desktop's)
     * @param string|null $edid xorg: a monitor with this EDID on the GPU (its refresh rate, e.g. the panel's 165 Hz)
     * @return string what was done
     */
    public function start(string $backend = 'xorg', ?array $size = null, float $timeout = 15.0, ?string $edid = null): string
    {
        if ($this->isRunning()) {
            $this->applyGeometry();
            return sprintf('%s is running already (%s)', $this->display, $this->backend() ?? 'unknown server');
        }

        $geometry = $this->hostGeometry();
        $size ??= $geometry['size'];
        $log = $this->launch($backend, $size, $edid, false);
        $x11 = $this->connect($backend, $log, $timeout);
        $x11->setWorkarea($geometry['workarea']);
        $this->copyKeyboard();

        return sprintf('Started %s on %s (%dx%d%s), log %s', $backend, $this->display, $size[0], $size[1], $edid !== null ? ', monitor ' . basename($edid) : '', $log);
    }

    /**
     * Starts a display for one browser: the server ends when its last client leaves (-terminate), so
     * with the browser of the session, whoever closes it. The connection returned holds the server
     * until the browser is on it: drop it after the session is created (a failed one leaves nothing).
     * The screen is the desktop's (xorg: the size is in the config of /etc/X11).
     */
    public function startForSession(string $backend = 'xorg', float $timeout = 15.0): X11
    {
        if (file_exists($this->socket()) || $this->pid() !== null) {
            throw new \RuntimeException("{$this->display} is taken");
        }

        $geometry = $this->hostGeometry();
        $log = $this->launch($backend, $geometry['size'], null, true);
        try {
            $x11 = $this->connect($backend, $log, $timeout);
        } catch (\RuntimeException $e) {
            // it would wait for its first client for ever
            $this->stop();
            throw $e;
        }
        $x11->setWorkarea($geometry['workarea']);
        $this->copyKeyboard();

        return $x11;
    }

    /** The XKB option of copyKeyboard(): Alt+Shift switches to the next layout */
    public const NEXT_LAYOUT = 'grp:alt_shift_toggle';

    /** @return list<string> the keyboard layouts of the display, in group order (us, ua, ...) */
    public function layouts(): array
    {
        $setxkbmap = trim((string) shell_exec('command -v setxkbmap 2>/dev/null'));
        if ($setxkbmap === '') {
            return [];
        }
        exec(sprintf('%s -display %s -query 2>/dev/null', escapeshellarg($setxkbmap), escapeshellarg($this->display)), $query);
        foreach ($query as $line) {
            if (preg_match('/^layout:\s*(.+)$/', $line, $m)) {
                return array_values(array_filter(array_map('trim', explode(',', $m[1]))));
            }
        }

        return [];
    }

    /**
     * Gives the display the keyboard layouts of the desktop (us, ua, ...): a server starts with us
     * alone, and x11vnc then puts the letters of the other layouts on keys that are no letters (Lang5,
     * Insert, ...), which a page reads in KeyboardEvent.code. setxkbmap with the desktop's layouts,
     * variants and options (xkbcomp's copy of the keymap keeps the first group only). Run while a
     * connection holds the server (setxkbmap's own would be its last client under -terminate).
     * False when it failed
     */
    public function copyKeyboard(): bool
    {
        $setxkbmap = trim((string) shell_exec('command -v setxkbmap 2>/dev/null'));
        if ($setxkbmap === '') {
            return false;
        }
        $host = $this->hostDisplay ?? (getenv('DISPLAY') ?: ':0');
        exec(sprintf('%s -display %s -query 2>/dev/null', escapeshellarg($setxkbmap), escapeshellarg($host)), $query, $code);
        $names = [];
        foreach ($query as $line) {
            if (preg_match('/^(\w+):\s*(.*)$/', $line, $m)) {
                $names[$m[1]] = trim($m[2]);
            }
        }
        if ($code !== 0 || ($names['layout'] ?? '') === '') {
            return false;
        }
        $command = [$setxkbmap, '-display', $this->display, '-layout', $names['layout']];
        if (($names['variant'] ?? '') !== '') {
            array_push($command, '-variant', $names['variant']);
        }
        if (($names['model'] ?? '') !== '') {
            array_push($command, '-model', $names['model']);
        }
        // Alt+Shift: the next layout, which a viewer over VNC sends (x11vnc switches no layout itself)
        $options = array_filter([...explode(',', $names['options'] ?? ''), self::NEXT_LAYOUT]);
        array_push($command, '-option', '', '-option', implode(',', array_unique($options)));
        exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>&1', $output, $code);

        return $code === 0;
    }

    /** Runs the server detached from this process (setsid): it outlives the command. Returns its log */
    private function launch(string $backend, array $size, ?string $edid, bool $untilLastClient): string
    {
        if (!in_array($backend, self::BACKENDS, true)) {
            throw new \InvalidArgumentException('Backend is one of ' . implode(', ', self::BACKENDS));
        }
        // -noreset: the server runs until stopped; -terminate: it ends when its last client leaves
        $lifetime = $untilLastClient ? '-terminate' : '-noreset';
        $command = match ($backend) {
            'xorg' => $this->xorgCommand($size, $edid, $lifetime),
            'xvfb' => [$this->binary('Xvfb', 'xvfb'), $this->display, '-screen', '0', sprintf('%dx%dx24', ...$size), '-nolisten', 'tcp', $lifetime],
            'xephyr' => [$this->binary('Xephyr', 'xserver-xephyr'), $this->display, '-screen', sprintf('%dx%d', ...$size), '-nolisten', 'tcp', $lifetime, '-title', "Silent isolated display {$this->display}"],
        };

        $log = $this->logFile($backend);
        Detached::run($command, $log);

        return $log;
    }

    /** The first connection to a server just launched: waits for its socket, connects once */
    private function connect(string $backend, string $log, float $timeout): X11
    {
        $deadline = microtime(true) + $timeout;
        while (true) {
            if (file_exists($this->socket())) {
                try {
                    return new X11($this->display);
                } catch (\RuntimeException) {
                    // the socket is there before the server accepts
                }
            }
            if (microtime(true) > $deadline) {
                throw new \RuntimeException(sprintf("%s did not start on %s, see %s:\n%s", $backend, $this->display, $log, $this->tail($log)));
            }
            usleep(50_000);
        }
    }

    public function stop(): bool
    {
        $pid = $this->pid();
        if ($pid === null || $this->backend() === null) {
            return false;
        }
        posix_kill($pid, SIGTERM);
        for ($i = 0; $i < 50 && self::alive($pid); $i++) {
            usleep(100_000);
        }

        return !self::alive($pid);
    }

    private static function alive(int $pid): bool
    {
        clearstatcache(true, "/proc/$pid");

        return is_dir("/proc/$pid");
    }

    /** The work area of the desktop on the display (screen.avail* of the hidden browser) */
    public function applyGeometry(?array $workarea = null): void
    {
        (new X11($this->display))->setWorkarea($workarea ?? $this->hostGeometry()['workarea']);
    }

    /** @return array{0: int, 1: int, 2: int, 3: int} work area of the hidden display */
    public function workarea(): array
    {
        $x11 = new X11($this->display);
        $size = $x11->screenSize();

        return $x11->workarea() ?? [0, 0, $size[0], $size[1]];
    }

    /** Config of the xorg backend: NVIDIA, no monitor, a virtual screen of $size */
    public function xorgConfig(array $size, ?string $edid = null): string
    {
        $busId = $this->nvidiaBusId();
        if ($edid === null) {
            // no monitor: a virtual screen, 60 Hz for the browser
            $output = "    Option \"AllowEmptyInitialConfiguration\" \"true\"\n    Option \"UseDisplayDevice\" \"none\"";
            $virtual = "        Virtual {$size[0]} {$size[1]}";
        } else {
            // a monitor that is not there, on the free output of the GPU: its EDID gives the mode and the
            // refresh rate; the port would refuse the pixel clock of a laptop panel without ModeValidation
            $out = self::XORG_OUTPUT;
            $output = implode("\n", [
                "    Option \"ConnectedMonitor\" \"$out\"",
                "    Option \"UseDisplayDevice\" \"$out\"",
                "    Option \"CustomEDID\" \"$out:$edid\"",
                "    Option \"ModeValidation\" \"$out: NoMaxPClkCheck, NoEdidMaxPClkCheck, NoMaxSizeCheck, NoHorizSyncCheck, NoVertRefreshCheck, NoDFPNativeResolutionCheck\"",
                "    Option \"MetaModes\" \"$out: nvidia-auto-select +0+0\"",
            ]);
            $virtual = '';
        }

        return <<<CONF
            # Silent isolated display: Xorg on the NVIDIA GPU without a monitor (modules/IsolatedDisplay)
            Section "ServerFlags"
                Option "AutoAddDevices" "false"
                Option "AutoAddGPU" "false"
                Option "AutoBindGPU" "false"
                Option "DontVTSwitch" "true"
            EndSection

            Section "Files"
                ModulePath "/usr/lib/x86_64-linux-gnu/nvidia/xorg"
                ModulePath "/usr/lib/xorg/modules"
            EndSection

            Section "Device"
                Identifier "silent-nvidia"
                Driver "nvidia"
                BusID "$busId"
            {$output}
            EndSection

            Section "Screen"
                Identifier "silent-screen"
                Device "silent-nvidia"
                DefaultDepth 24
                SubSection "Display"
                    Depth 24
            {$virtual}
                EndSubSection
            EndSection

            Section "ServerLayout"
                Identifier "silent-hidden"
                Screen "silent-screen"
            EndSection

            CONF;
    }

    /** Writes the xorg config to var/isolated-display and returns its path */
    public function writeXorgConfig(array $size, ?string $edid = null): string
    {
        $path = IsolatedDisplay::sharedDir(null, true) . '/' . self::XORG_CONFIG;
        file_put_contents($path, $this->xorgConfig($size, $edid));

        return $path;
    }

    /** @return list<string> */
    private function xorgCommand(array $size, ?string $edid, string $lifetime): array
    {
        $installed = '/etc/X11/' . self::XORG_CONFIG;
        $generated = $this->writeXorgConfig($size, $edid);
        if (!is_file($installed) || self::settings((string) file_get_contents($installed)) !== self::settings((string) file_get_contents($generated))) {
            throw new NeedsInstallException(
                'Xorg reads the config of a server not run by root only from /etc/X11: install it there once (sudo), then start again.',
                sprintf('sudo install -m 644 %s %s', escapeshellarg($generated), $installed),
            );
        }

        // a seat other than seat0: Xorg takes no VT and no input devices, the desktop is not touched
        // the displays share the seat: tried with three at once
        return ['/usr/lib/xorg/Xorg', $this->display, '-config', self::XORG_CONFIG, '-seat', 'seat-silent', '-nolisten', 'tcp', $lifetime, '-novtswitch'];
    }

    /** A config without its comments: what Xorg reads of it */
    private static function settings(string $config): string
    {
        return implode("\n", array_filter(array_map('trim', explode("\n", $config)), static fn (string $l): bool => $l !== '' && !str_starts_with($l, '#')));
    }

    private function nvidiaBusId(): string
    {
        $out = trim((string) shell_exec('nvidia-smi --query-gpu=pci.bus_id --format=csv,noheader 2>/dev/null'));
        // 00000000:01:00.0 -> PCI:1:0:0 (decimal)
        if (!preg_match('/^[0-9A-Fa-f]+:([0-9A-Fa-f]+):([0-9A-Fa-f]+)\.([0-9A-Fa-f]+)/', strtok($out, "\n") ?: '', $m)) {
            throw new \RuntimeException('No NVIDIA GPU found (nvidia-smi): the xorg backend needs one');
        }

        return sprintf('PCI:%d:%d:%d', hexdec($m[1]), hexdec($m[2]), hexdec($m[3]));
    }

    private function binary(string $name, string $package): string
    {
        $path = trim((string) shell_exec('command -v ' . escapeshellarg($name) . ' 2>/dev/null'));
        if ($path === '') {
            throw new \RuntimeException("$name is not installed (package $package)");
        }

        return $path;
    }

    private function logFile(string $backend): string
    {
        return IsolatedDisplay::sharedDir(null, true) . sprintf('/%s-%d.log', $backend, $this->number());
    }

    private function tail(string $file): string
    {
        $lines = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [];
        if ($lines === [] && $file !== '') {
            $rootless = sprintf('%s/.local/share/xorg/Xorg.%d.log', getenv('HOME'), $this->number());
            $lines = is_file($rootless) ? file($rootless, FILE_IGNORE_NEW_LINES) : [];
        }

        return implode("\n", array_slice($lines ?: [], -15));
    }
}
