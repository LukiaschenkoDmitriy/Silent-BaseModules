<?php declare(strict_types=1);

namespace Modules\IsolatedDisplay;

use Silent\Core\Command\CDP\CdpCall;
use Silent\Core\DTO\Capabilities\Chrome\ChromeSwitches;
use Silent\Core\Env\Env;
use Silent\Core\Module\Module;
use Silent\Core\Project;
use Silent\Core\WebDriver\Events\AfterCreateSessionEvent;
use Silent\Core\WebDriver\Events\BeforeCreateSessionEvent;
use Silent\Core\WebDriver\Events\SessionNotCreatedEvent;
use Silent\Core\WebDriver\WebDriverInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Runs the browser of each new session on an X display of its own, nobody looks at: a normal windowed
 * Chrome (not headless) alone on its screen. Nothing appears on the desktop, clicks and keys never
 * reach it, its window has the focus and its pages are visible.
 *
 *   Setup::modules(): IsolatedDisplay::class
 *   or IsolatedDisplay::class => ['backend' => 'xvfb', 'required' => true]
 *
 * The display ends with the browser (X server -terminate): whoever closes the session (Silent, the API,
 * the grid's timeout), nothing is left. bin/silent display lists them with their sessions.
 *
 * Params: IsolatedDisplayParams (bin/silent module:params IsolatedDisplay): display, backend, required,
 * window (workarea, size with width and height, chrome)
 * SILENT_ISOLATED_DISPLAY: 0 turns it off (to watch a run), :N puts every session on that display.
 *
 * Why a display: on the desktop a minimized window is hidden for its pages, and any mouse press makes
 * Chrome activate its window, which brings it back. The display has no window manager: W3C
 * maximize/fullscreen do nothing there, set the window rect. Only host nodes see it (the browser runs
 * on the machine of the display).
 */
class IsolatedDisplay extends Module
{
    public const ENV = 'SILENT_ISOLATED_DISPLAY';
    public const SESSION = 'session';

    /** The display the session being created goes to */
    private ?string $display = null;

    /** Holds the display of a session until its browser is on it */
    private ?X11 $holder = null;

    public static function getDescription(): string
    {
        return 'Runs the browser of each session on an X display of its own, not headless';
    }

    /** 'session', a display :N, or null when SILENT_ISOLATED_DISPLAY turns it off */
    public static function mode(): ?string
    {
        $value = strtolower(trim((string) Env::get(self::ENV, self::SESSION)));
        if (in_array($value, ['0', 'false', 'no', 'off'], true)) {
            return null;
        }

        return preg_match('/^:\d+$/', $value) ? $value : self::SESSION;
    }

    /** The shared display bin/silent display start runs by default */
    public static function sharedDisplay(): string
    {
        $mode = static::mode();

        return $mode !== null && $mode !== self::SESSION ? $mode : ':2';
    }

    public function listeners(EventDispatcherInterface $dispatcher): void
    {
        $dispatcher->addListener(BeforeCreateSessionEvent::class, function (BeforeCreateSessionEvent $event): void {
            $this->display = null;
            $this->holder = null;

            $mode = static::mode();
            if ($mode === null) {
                static::log(self::ENV . ' is off: the window shows on the desktop');
                return;
            }
            $params = $this->params();
            // a user in a space never goes on the display of another, or on the desktop
            if (Project::space() === null) {
                $mode = $params->display !== '' ? $params->display : $mode;
            } else {
                $mode = self::SESSION;
            }

            try {
                if ($mode === self::SESSION) {
                    [$display, $this->holder] = (new Displays())->open($params->backend->value);
                    $this->display = $display->display;
                } elseif (X11::reachable($mode)) {
                    $this->display = $mode;
                } else {
                    throw new \RuntimeException("No X server on $mode: start it with bin/silent display start -d $mode");
                }
            } catch (\RuntimeException $e) {
                if ($params->required) {
                    throw $e;
                }
                static::log($e->getMessage() . '. The window shows on the desktop');
                return;
            }

            $event->capabilities->chromeOptions()->arg(ChromeSwitches::Display, $this->display);
        });

        $dispatcher->addListener(AfterCreateSessionEvent::class, function (AfterCreateSessionEvent $event): void {
            if ($this->display === null) {
                return;
            }
            $bounds = static::placeWindow($event->webdriver, $this->display, $this->params()->placement());

            $own = $this->holder !== null;
            $focused = null;
            if ($own) {
                (new Displays())->bind($this->display, (string) $event->session->sessionId);
                // alone on its display: the browser gets the focus a window manager would give it
                $focused = $this->holder->focusMain();
                // the browser holds the display now: it ends with it
                $this->holder = null;
            }

            static::log(sprintf(
                'Browser on %s display %s%s%s',
                $own ? 'its own' : 'the shared',
                $this->display,
                $bounds !== null ? sprintf(', window %dx%d', $bounds['width'], $bounds['height']) : '',
                $own && $focused === null ? ', no window to focus' : '',
            ));
        });

        // no browser came: its display ends with the last connection, this one
        $dispatcher->addListener(SessionNotCreatedEvent::class, function (): void {
            $this->holder = null;
            $this->display = null;
        });
    }

    /**
     * Sets the window of the current tab: 'workarea' fills the work area of the display (as maximized
     * on the desktop), [width, height] an outer size at the top left of the work area.
     *
     * @param 'workarea'|array{0: int, 1: int}|null $window
     */
    public static function placeWindow(WebDriverInterface $webdriver, string $display, string|array|null $window = 'workarea'): ?array
    {
        if ($window === null) {
            return null;
        }

        [$left, $top, $width, $height] = (new Display($display))->workarea();
        if (is_array($window)) {
            [$width, $height] = array_map('intval', array_values($window));
        }

        $windowId = $webdriver->executeCDP(new CdpCall('Browser.getWindowForTarget'))['windowId'];
        $webdriver->executeCDP(new CdpCall('Browser.setWindowBounds', [
            'windowId' => $windowId,
            'bounds' => ['left' => $left, 'top' => $top, 'width' => $width, 'height' => $height],
        ]));

        return $webdriver->executeCDP(new CdpCall('Browser.getWindowBounds', ['windowId' => $windowId]))['bounds'];
    }

    public static function paramsClass(): ?string
    {
        return IsolatedDisplayParams::class;
    }

    public function params(): IsolatedDisplayParams
    {
        $params = parent::params();
        \assert($params instanceof IsolatedDisplayParams);

        return $params;
    }
}
