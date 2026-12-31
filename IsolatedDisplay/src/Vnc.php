<?php declare(strict_types=1);

namespace Modules\IsolatedDisplay;

use Silent\Core\Project;

/**
 * A look at the display of a session over VNC, for one viewer: x11vnc on a free port of localhost, with
 * a password of its own, that ends when its viewer leaves (or when none comes in time). It is a client
 * of the display: a display of a session would outlive its browser while it runs, so it never stays.
 *
 * noVNC connects to the port with a WebSocket (x11vnc takes both on it).
 */
final class Vnc
{
    public const FIRST_PORT = 5910;
    public const LAST_PORT = 5999;
    /** Seconds a viewer has to connect */
    public const CONNECT_WITHIN = 30;

    /**
     * The display a session is on: its own, or the shared one SILENT_ISOLATED_DISPLAY names (not for a space)
     */
    public static function displayOf(string $sessionId): ?string
    {
        $own = (new Displays())->of($sessionId);
        if ($own !== null) {
            return $own;
        }
        // the shared one shows the browsers of everyone on it
        if (Project::space() !== null) {
            return null;
        }
        $mode = IsolatedDisplay::mode();

        return $mode !== null && $mode !== IsolatedDisplay::SESSION && (new Display($mode))->isRunning() ? $mode : null;
    }

    /**
     * Starts x11vnc for one viewer on the display
     *
     * @return array{display: string, host: string, port: int, password: string, connectWithin: int, layouts: list<string>}
     */
    public static function open(string $display, float $timeout = 5.0): array
    {
        $binary = trim((string) shell_exec('command -v x11vnc 2>/dev/null'));
        if ($binary === '') {
            throw new \RuntimeException('x11vnc is not installed (sudo apt install x11vnc)');
        }
        if (!(new Display($display))->isRunning()) {
            throw new \RuntimeException("Nothing runs on $display");
        }

        $dir = IsolatedDisplay::sharedDir('isolated-display/vnc', true);
        // VNC reads 8 characters of a password
        $password = substr(bin2hex(random_bytes(8)), 0, 8);
        $port = self::freePort();

        $passwordFile = tempnam($dir, 'pass');
        chmod($passwordFile, 0600);
        file_put_contents($passwordFile, $password . "\n");

        $log = sprintf('%s/x11vnc-%d.log', $dir, (new Display($display))->number());
        $command = [
            $binary, '-display', $display,
            '-rfbport', (string) $port, '-localhost',
            // x11vnc deletes the file once read
            '-passwdfile', 'rm:' . $passwordFile,
            // one viewer, then it ends; none in time, it ends too
            '-once', '-timeout', (string) self::CONNECT_WITHIN,
            '-shared', '-noxdamage', '-quiet',
            // a key of the viewer goes to the key and layout group of the display that types it, the
            // other layouts' letters included (the display has the desktop's, Display::copyKeyboard())
            '-xkb',
        ];
        Detached::run($command, $log);
        // the viewer counts the layouts from the first (SilentVnc in the CRM): one before it may have left another
        if (X11::available()) {
            (new X11($display))->lockKeyboardGroup(0);
        }

        $deadline = microtime(true) + $timeout;
        while (!self::listening($port)) {
            if (microtime(true) > $deadline) {
                @unlink($passwordFile);
                throw new \RuntimeException(sprintf("x11vnc did not start on %s, see %s:\n%s", $display, $log, implode("\n", array_slice(file($log, FILE_IGNORE_NEW_LINES) ?: [], -10))));
            }
            usleep(100_000);
        }

        return ['display' => $display, 'host' => '127.0.0.1', 'port' => $port, 'password' => $password, 'connectWithin' => self::CONNECT_WITHIN, 'layouts' => (new Display($display))->layouts()];
    }

    private static function freePort(): int
    {
        for ($port = self::FIRST_PORT; $port <= self::LAST_PORT; $port++) {
            $server = @stream_socket_server("tcp://127.0.0.1:$port");
            if ($server !== false) {
                fclose($server);

                return $port;
            }
        }

        throw new \RuntimeException(sprintf('No free port from %d to %d', self::FIRST_PORT, self::LAST_PORT));
    }

    /** Whether something listens on the port of localhost: read from /proc, a probe would be the viewer of -once */
    private static function listening(int $port): bool
    {
        // local address 127.0.0.1:port, state 0A (LISTEN)
        $needle = sprintf('0100007F:%04X', $port);
        foreach (file('/proc/net/tcp', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $fields = preg_split('/\s+/', trim($line));
            if (($fields[1] ?? '') === $needle && ($fields[3] ?? '') === '0A') {
                return true;
            }
        }

        return false;
    }
}
