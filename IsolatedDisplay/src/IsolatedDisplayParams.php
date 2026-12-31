<?php declare(strict_types=1);

namespace Modules\IsolatedDisplay;

use Silent\Core\Module\Params\Param;

/** The params of IsolatedDisplay (bin/silent module:params IsolatedDisplay) */
final class IsolatedDisplayParams
{
    public function __construct(
        #[Param('Display', "session: a display for each session, from :10 up; :N: every session on one display started by hand (bin/silent display start -d :N)", example: 'session')]
        public string $display = IsolatedDisplay::SESSION,

        #[Param('X server', 'The server of a display of a session: xorg on the NVIDIA GPU (real WebGL) or xvfb (no GPU)')]
        public DisplayBackend $backend = DisplayBackend::Xorg,

        #[Param('Required', 'Fail the session when it gets no display; else a warning, and the window shows on the desktop')]
        public bool $required = false,

        #[Param('Window', 'workarea: fills the work area, as a maximized window; size: width × height below; chrome: as Chrome opens it')]
        public WindowPlacement $window = WindowPlacement::Workarea,

        #[Param('Window width', 'Outer width, with window: size', min: 200)]
        public ?int $width = null,

        #[Param('Window height', 'Outer height, with window: size', min: 200)]
        public ?int $height = null,
    ) {
        if ($this->window === WindowPlacement::Size && ($this->width === null || $this->height === null)) {
            throw new \InvalidArgumentException('window: size needs width and height');
        }
    }

    /** Before: window was 'workarea', [width, height] or null */
    public static function upgrade(array $raw): array
    {
        if (array_key_exists('window', $raw)) {
            if ($raw['window'] === null) {
                $raw['window'] = WindowPlacement::Chrome->value;
            } elseif (is_array($raw['window'])) {
                [$raw['width'], $raw['height']] = array_values($raw['window']) + [null, null];
                $raw['window'] = WindowPlacement::Size->value;
            }
        }

        return $raw;
    }

    /** As IsolatedDisplay::placeWindow() takes it */
    public function placement(): string|array|null
    {
        return match ($this->window) {
            WindowPlacement::Workarea => 'workarea',
            WindowPlacement::Size => [(int) $this->width, (int) $this->height],
            WindowPlacement::Chrome => null,
        };
    }
}
