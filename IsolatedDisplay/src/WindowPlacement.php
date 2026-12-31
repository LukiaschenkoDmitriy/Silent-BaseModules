<?php declare(strict_types=1);

namespace Modules\IsolatedDisplay;

/** Where IsolatedDisplay puts the window of the browser on its display */
enum WindowPlacement: string
{
    /** The work area, as a maximized window on the desktop */
    case Workarea = 'workarea';
    /** width × height of the params */
    case Size = 'size';
    /** As Chrome opens it */
    case Chrome = 'chrome';
}
