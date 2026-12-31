<?php declare(strict_types=1);

namespace Modules\IsolatedDisplay;

/**
 * Runs a server (Xorg, x11vnc) in the background, detached from this process: its own session
 * (setsid), and none of the files this process has open. Started from a web server, it would else keep
 * the listening socket of that server: the port stays taken while the display lives.
 */
final class Detached
{
    /** @param list<string> $command */
    public static function run(array $command, string $log): void
    {
        // closes every descriptor above stderr the shell inherited, then becomes the server
        $closeInherited = 'for fd in /proc/$$/fd/*; do fd=${fd##*/}; [ "$fd" -gt 2 ] && eval "exec $fd>&-" 2>/dev/null; done';
        $script = sprintf(
            '%s; exec setsid %s > %s 2>&1 < /dev/null',
            $closeInherited,
            implode(' ', array_map('escapeshellarg', $command)),
            escapeshellarg($log),
        );
        // bash: dash takes no descriptor above 9 in a redirection, and a web server has some
        exec(sprintf('bash -c %s > /dev/null 2>&1 &', escapeshellarg($script)));
    }
}
