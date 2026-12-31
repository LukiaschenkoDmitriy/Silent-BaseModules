<?php declare(strict_types=1);

namespace Modules\IsolatedDisplay;

/** The X server of a display of a session */
enum DisplayBackend: string
{
    /** On the NVIDIA GPU: real WebGL */
    case Xorg = 'xorg';
    /** In memory, no GPU */
    case Xvfb = 'xvfb';
}
