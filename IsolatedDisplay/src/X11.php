<?php declare(strict_types=1);

namespace Modules\IsolatedDisplay;

/**
 * The little of Xlib the module needs (screen size, EWMH work area, windows, focus), through PHP FFI and
 * libX11, so nothing has to be installed (no wmctrl, xdotool).
 */
final class X11
{
    private static ?\FFI $ffi = null;
    private \FFI\CData $display;
    private int $root;

    public function __construct(?string $display = null)
    {
        if (!self::available()) {
            throw new \RuntimeException('X11 needs PHP FFI: the ffi extension, and ffi.enable=1 outside the command line');
        }
        self::$ffi ??= \FFI::cdef(<<<'C'
            typedef unsigned long XID;
            typedef XID Window;
            typedef unsigned long Atom;
            typedef struct _XDisplay Display;
            typedef struct {
                int type; unsigned long serial; int send_event; Display *display; Window window;
                Atom message_type; int format; long l[5];
            } XClientMessageEvent;
            typedef union { int type; XClientMessageEvent xclient; long pad[24]; } XEvent;
            Display *XOpenDisplay(const char *name);
            int XCloseDisplay(Display *display);
            Window XDefaultRootWindow(Display *display);
            Atom XInternAtom(Display *display, const char *name, int only_if_exists);
            int XGetWindowProperty(Display *display, Window w, Atom property, long offset, long length, int del,
                Atom req_type, Atom *actual_type, int *actual_format, unsigned long *nitems,
                unsigned long *bytes_after, unsigned char **prop);
            int XSendEvent(Display *display, Window w, int propagate, long event_mask, XEvent *event);
            int XFlush(Display *display);
            int XFree(void *data);
            int XDisplayWidth(Display *display, int screen);
            int XDisplayHeight(Display *display, int screen);
            int XChangeProperty(Display *display, Window w, Atom property, Atom type, int format, int mode,
                const unsigned char *data, int nelements);
            int XSync(Display *display, int discard);
            typedef struct {
                int x, y; int width, height; int border_width; int depth; void *visual; Window root;
                int class; int bit_gravity; int win_gravity; int backing_store; unsigned long backing_planes;
                unsigned long backing_pixel; int save_under; XID colormap; int map_installed; int map_state;
                long all_event_masks; long your_event_mask; long do_not_propagate_mask; int override_redirect;
                void *screen;
            } XWindowAttributes;
            int XQueryTree(Display *display, Window w, Window *root_return, Window *parent_return,
                Window **children_return, unsigned int *nchildren_return);
            int XGetWindowAttributes(Display *display, Window w, XWindowAttributes *attributes);
            int XRaiseWindow(Display *display, Window w);
            int XSetInputFocus(Display *display, Window focus, int revert_to, unsigned long time);
            int XkbLockGroup(Display *display, unsigned int device_spec, unsigned int group);
            C, 'libX11.so.6');

        $name = $display ?? (getenv('DISPLAY') ?: ':0');
        $handle = self::$ffi->XOpenDisplay($name);
        if ($handle === null) {
            throw new \RuntimeException("Cannot open the X display $name");
        }
        $this->display = $handle;
        $this->root = (int) self::$ffi->XDefaultRootWindow($handle);
    }

    public function __destruct()
    {
        self::$ffi->XCloseDisplay($this->display);
    }

    /** FFI is usable: loaded, and enabled (by default only on the command line: ffi.enable=preload) */
    public static function available(): bool
    {
        if (!extension_loaded('ffi') || PHP_OS_FAMILY !== 'Linux') {
            return false;
        }
        $enable = strtolower((string) ini_get('ffi.enable'));

        return in_array($enable, ['1', 'on', 'true', 'yes'], true) || ($enable === 'preload' && PHP_SAPI === 'cli');
    }

    /** Whether an X server answers on the display */
    public static function reachable(string $display): bool
    {
        if (!self::available()) {
            return file_exists('/tmp/.X11-unix/X' . ltrim(strtok($display, '.'), ':'));
        }
        try {
            new self($display);
            return true;
        } catch (\RuntimeException) {
            return false;
        }
    }

    /** @return array{0: int, 1: int} */
    public function screenSize(): array
    {
        return [self::$ffi->XDisplayWidth($this->display, 0), self::$ffi->XDisplayHeight($this->display, 0)];
    }

    /** Usable area of the current workspace (without panels and docks), null without a window manager */
    public function workarea(): ?array
    {
        $values = $this->cardinals($this->root, '_NET_WORKAREA', 'CARDINAL');
        $index = 4 * $this->currentWorkspace();
        $area = array_slice($values, isset($values[$index + 3]) ? $index : 0, 4);

        return count($area) === 4 ? $area : null;
    }

    /**
     * Sets the work area a window manager would publish, for a display without one: Chrome reads it
     * for screen.availLeft/availTop/availWidth/availHeight.
     *
     * @param array{0: int, 1: int, 2: int, 3: int} $area x, y, width, height
     */
    public function setWorkarea(array $area): void
    {
        $this->setCardinals($this->root, '_NET_NUMBER_OF_DESKTOPS', [1]);
        $this->setCardinals($this->root, '_NET_CURRENT_DESKTOP', [0]);
        $this->setCardinals($this->root, '_NET_WORKAREA', array_values($area));
        self::$ffi->XSync($this->display, 0);
    }

    /** @param list<int> $values */
    private function setCardinals(int $window, string $property, array $values): void
    {
        $data = self::$ffi->new(sprintf('unsigned long[%d]', count($values)));
        foreach ($values as $i => $value) {
            $data[$i] = $value;
        }
        self::$ffi->XChangeProperty(
            $this->display, $window, self::$ffi->XInternAtom($this->display, $property, 0),
            self::$ffi->XInternAtom($this->display, 'CARDINAL', 0), 32, 0,
            \FFI::cast('unsigned char *', \FFI::addr($data[0])), count($values),
        );
    }

    /**
     * Top-level windows that show (mapped, not override-redirect like menus and tooltips), the largest
     * first: on a display without a window manager, the windows of the browser
     *
     * @return list<int>
     */
    public function shownWindows(): array
    {
        $ffi = self::$ffi;
        $root = $ffi->new('Window');
        $parent = $ffi->new('Window');
        $children = $ffi->new('Window *');
        $count = $ffi->new('unsigned int');
        if ($ffi->XQueryTree($this->display, $this->root, \FFI::addr($root), \FFI::addr($parent), \FFI::addr($children), \FFI::addr($count)) === 0) {
            return [];
        }

        $shown = [];
        $attributes = $ffi->new('XWindowAttributes');
        for ($i = 0; $i < $count->cdata; $i++) {
            $window = (int) $children[$i];
            // IsViewable = 2
            if ($ffi->XGetWindowAttributes($this->display, $window, \FFI::addr($attributes)) !== 0
                && $attributes->map_state === 2 && $attributes->override_redirect === 0) {
                $shown[$window] = $attributes->width * $attributes->height;
            }
        }
        if (!\FFI::isNull($children)) {
            $ffi->XFree($children);
        }
        arsort($shown);

        return array_keys($shown);
    }

    /** Locks the keyboard on layout $group (0: the first of setxkbmap's list) */
    public function lockKeyboardGroup(int $group): void
    {
        // XkbUseCoreKbd
        self::$ffi->XkbLockGroup($this->display, 0x0100, $group);
        self::$ffi->XFlush($this->display);
    }

    /**
     * Gives the keyboard focus to the largest window that shows, waiting for one: what a window
     * manager does for the window it activates (document.hasFocus() is true then). Returns the window.
     */
    public function focusMain(float $timeout = 5.0): ?int
    {
        $deadline = microtime(true) + $timeout;
        do {
            $window = $this->shownWindows()[0] ?? null;
            if ($window !== null) {
                self::$ffi->XRaiseWindow($this->display, $window);
                // RevertToParent = 2, CurrentTime = 0
                self::$ffi->XSetInputFocus($this->display, $window, 2, 0);
                self::$ffi->XSync($this->display, 0);

                return $window;
            }
            usleep(100_000);
        } while (microtime(true) < $deadline);

        return null;
    }

    /** @return list<int> top-level windows the window manager knows */
    public function windows(): array
    {
        return $this->cardinals($this->root, '_NET_CLIENT_LIST', 'WINDOW');
    }

    public function name(int $window): string
    {
        return $this->string($window, '_NET_WM_NAME', 'UTF8_STRING');
    }

    /** Workspace of a window, null when it is on all of them */
    public function workspace(int $window): ?int
    {
        $value = $this->cardinals($window, '_NET_WM_DESKTOP', 'CARDINAL')[0] ?? null;

        return $value === null || $value < 0 || $value === 0xFFFFFFFF ? null : $value;
    }

    public function currentWorkspace(): int
    {
        return $this->cardinals($this->root, '_NET_CURRENT_DESKTOP', 'CARDINAL')[0] ?? 0;
    }

    public function workspaceCount(): int
    {
        return $this->cardinals($this->root, '_NET_NUMBER_OF_DESKTOPS', 'CARDINAL')[0] ?? 1;
    }

    /** First window whose name contains $text, waiting for it up to $timeout seconds */
    public function find(string $text, float $timeout = 5.0): ?int
    {
        $deadline = microtime(true) + $timeout;
        do {
            foreach ($this->windows() as $window) {
                if (str_contains($this->name($window), $text)) {
                    return $window;
                }
            }
            usleep(100_000);
        } while (microtime(true) < $deadline);

        return null;
    }

    /** @return list<int> */
    private function cardinals(int $window, string $property, string $type): array
    {
        [$data, $count] = $this->property($window, $property, $type);
        if ($data === null) {
            return [];
        }
        $longs = \FFI::cast('unsigned long *', $data);
        $values = [];
        for ($i = 0; $i < $count; $i++) {
            $values[] = $longs[$i];
        }
        self::$ffi->XFree($data);

        return $values;
    }

    private function string(int $window, string $property, string $type): string
    {
        [$data, $count] = $this->property($window, $property, $type);
        if ($data === null) {
            return '';
        }
        $text = \FFI::string($data, $count);
        self::$ffi->XFree($data);

        return $text;
    }

    /** @return array{0: ?\FFI\CData, 1: int} */
    private function property(int $window, string $property, string $type): array
    {
        $ffi = self::$ffi;
        $actualType = $ffi->new('Atom');
        $format = $ffi->new('int');
        $count = $ffi->new('unsigned long');
        $after = $ffi->new('unsigned long');
        $data = $ffi->new('unsigned char *');

        $status = $ffi->XGetWindowProperty(
            $this->display, $window, $ffi->XInternAtom($this->display, $property, 0), 0, 1 << 16, 0,
            $ffi->XInternAtom($this->display, $type, 0), \FFI::addr($actualType), \FFI::addr($format),
            \FFI::addr($count), \FFI::addr($after), \FFI::addr($data),
        );
        if ($status !== 0 || \FFI::isNull($data)) {
            return [null, 0];
        }
        if ($count->cdata === 0) {
            $ffi->XFree($data);
            return [null, 0];
        }

        return [$data, $count->cdata];
    }
}
